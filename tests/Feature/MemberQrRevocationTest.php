<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberQrRevocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('v', 32))]);
        config(['app.url' => 'https://members.unity.example']);
    }

    public function test_authorized_staff_can_revoke_qr_without_changing_hash_and_verification_fails(): void
    {
        $staff = User::factory()->create();
        [$member, $qr, $token] = $this->memberWithQr();
        $originalHash = $qr->token_hash;

        $this->actingAs($staff)->post(route('members.qr.revoke', $member))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('status', 'Membership QR code revoked successfully.');

        $this->assertSame($originalHash, $qr->fresh()->token_hash);
        $this->assertNotNull($qr->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.qr_revoked',
            'record_type' => Member::class,
            'record_id' => $member->id,
            'user_id' => $staff->id,
        ]);
        $this->assertSame(1, AuditLog::where('action', 'member.qr_revoked')->count());
        $this->assertNull(AuditLog::where('action', 'member.qr_revoked')->firstOrFail()->details);

        $this->get(route('verification.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('This QR code has been revoked and is no longer valid.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');

        $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertOk()
            ->assertSee('This QR code has been revoked and is no longer valid.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_repeated_revoke_is_idempotent_and_does_not_duplicate_audit_event(): void
    {
        $staff = User::factory()->create();
        [$member, $qr] = $this->memberWithQr();

        $this->actingAs($staff)->post(route('members.qr.revoke', $member))->assertRedirect();
        $revokedAt = $qr->fresh()->revoked_at->toDateTimeString();

        $this->post(route('members.qr.revoke', $member))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('status', 'Membership QR code was already revoked.');

        $this->assertSame($revokedAt, $qr->fresh()->revoked_at->toDateTimeString());
        $this->assertSame(1, AuditLog::where('action', 'member.qr_revoked')->count());
    }

    public function test_guests_and_unsupported_roles_cannot_revoke_qr(): void
    {
        [$member, $qr] = $this->memberWithQr();

        $this->post(route('members.qr.revoke', $member))->assertRedirect(route('login'));
        $unsupported = User::factory()->create(['role' => 'member']);
        $this->actingAs($unsupported)->post(route('members.qr.revoke', $member))->assertForbidden();

        $this->assertNull($qr->fresh()->revoked_at);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_missing_qr_returns_a_failure_message_without_audit_event(): void
    {
        $staff = User::factory()->create();
        $member = Member::create([
            'member_number' => 'US-QR-REVOKE-NONE',
            'full_name' => 'Amina Otieno',
            'national_id' => '87654321',
            'phone' => '0712345679',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);

        $this->actingAs($staff)->post(route('members.qr.revoke', $member))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('error', 'No membership QR code exists to revoke.');
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_revoke_form_is_visible_only_for_active_qr_and_uses_confirmation_and_csrf(): void
    {
        $staff = User::factory()->create();
        [$member, $qr] = $this->memberWithQr();

        $this->actingAs($staff)->get(route('members.show', $member))
            ->assertOk()->assertSee('Revoke QR Code')
            ->assertSee('data-confirm="Revoke this membership QR code?', false)
            ->assertSee('/js/qr-revoke-confirm.js')
            ->assertSee('name="_token"', false);

        $route = app('router')->getRoutes()->getByName('members.qr.revoke');
        $this->assertContains('POST', $route->methods());
        $this->assertContains('auth', $route->middleware());
        $this->assertContains('web', $route->middleware());
        $this->assertContains(ValidateCsrfToken::class, app('router')->getMiddlewareGroups()['web']);

        $qr->update(['revoked_at' => now()]);
        $this->get(route('members.show', $member))
            ->assertOk()->assertDontSee('Revoke QR Code')
            ->assertSee('This QR code has been revoked and cannot be reactivated.')
            ->assertSee('Generate New QR Code');
    }

    private function memberWithQr(): array
    {
        $member = Member::create([
            'member_number' => 'US-QR-REVOKE-01',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);

        $qr = app(QrCodeService::class)->ensureFor($member);
        $token = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('v', 32));

        return [$member, $qr, $token];
    }
}
