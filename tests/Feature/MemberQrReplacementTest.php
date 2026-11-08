<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class MemberQrReplacementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        config(['app.url' => 'https://members.unity.example']);
    }

    public function test_authorized_staff_can_issue_a_distinct_replacement_and_old_token_stays_revoked(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        $oldQr = app(QrCodeService::class)->ensureFor($member);
        $oldHash = $oldQr->token_hash;
        $oldToken = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('k', 32));

        $this->actingAs($staff)->post(route('members.qr.revoke', $member))->assertRedirect();
        $this->get(route('members.show', $member))->assertOk()
            ->assertSee('Generate New QR Code')
            ->assertSee('data-confirm="Generate a replacement QR code?', false);

        $this->post(route('members.qr.replace', $member))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('status', 'A new membership QR code was generated.');

        $this->assertDatabaseCount('qr_codes', 2);
        $oldQr->refresh();
        $newQr = QrCode::query()->where('member_id', $member->id)->latest('id')->firstOrFail();
        $this->assertSame($oldHash, $oldQr->token_hash);
        $this->assertNotNull($oldQr->revoked_at);
        $this->assertNull($newQr->revoked_at);
        $this->assertNotSame($oldQr->token_hash, $newQr->token_hash);
        $this->assertSame(1, AuditLog::where('action', 'member.qr_replaced')->count());
        $this->assertNull(AuditLog::where('action', 'member.qr_replaced')->firstOrFail()->details);

        $member->unsetRelation('qrCode');
        $newUrl = app(QrCodeService::class)->verificationUrlFor($member);
        $newToken = basename(parse_url($newUrl, PHP_URL_PATH));
        $this->assertSame(64, strlen($newToken));
        $this->assertSame(hash('sha256', $newToken), $newQr->token_hash);

        $this->get(route('verification.show', ['token' => $newToken]))
            ->assertOk()
            ->assertSee('Verify membership')
            ->assertDontSee($member->full_name)
            ->assertDontSee('Membership status:');
        $this->post(route('verification.submit', ['token' => $newToken]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertOk()->assertSee('Membership status:')->assertSee($member->full_name);

        $this->get(route('verification.show', ['token' => $oldToken]))
            ->assertOk()
            ->assertSee('This QR code has been revoked and is no longer valid.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee('Membership status:');
        $this->post(route('verification.submit', ['token' => $oldToken]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertOk()
            ->assertSee('This QR code has been revoked and is no longer valid.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee('Membership status:');
    }

    public function test_repeated_replacement_request_does_not_create_a_second_active_qr_or_audit_event(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        app(QrCodeService::class)->ensureFor($member);
        $this->actingAs($staff)->post(route('members.qr.revoke', $member))->assertRedirect();
        $this->post(route('members.qr.replace', $member))->assertRedirect();

        $this->post(route('members.qr.replace', $member))
            ->assertRedirect(route('members.show', $member))
            ->assertSessionHas('status', 'An active membership QR code already exists.');

        $this->assertDatabaseCount('qr_codes', 2);
        $this->assertSame(1, QrCode::where('member_id', $member->id)->whereNull('revoked_at')->count());
        $this->assertSame(1, AuditLog::where('action', 'member.qr_replaced')->count());
    }

    public function test_guests_and_unauthorized_roles_cannot_replace_a_qr_code(): void
    {
        $member = $this->createMember();
        $qr = app(QrCodeService::class)->ensureFor($member);
        $qr->update(['revoked_at' => now()]);

        $this->post(route('members.qr.replace', $member))->assertRedirect(route('login'));
        $unsupported = User::factory()->create(['role' => 'member']);
        $this->actingAs($unsupported)->post(route('members.qr.replace', $member))->assertForbidden();

        $this->assertDatabaseCount('qr_codes', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_replacement_action_is_post_authenticated_csrf_protected_and_hidden_when_active(): void
    {
        $staff = User::factory()->create();
        $member = $this->createMember();
        $qr = app(QrCodeService::class)->ensureFor($member);

        $this->actingAs($staff)->get(route('members.show', $member))
            ->assertOk()->assertDontSee('Generate New QR Code');
        $route = app('router')->getRoutes()->getByName('members.qr.replace');
        $this->assertContains('POST', $route->methods());
        $this->assertContains('auth', $route->middleware());
        $this->assertContains('web', $route->middleware());
        $this->assertContains(ValidateCsrfToken::class, app('router')->getMiddlewareGroups()['web']);

        $qr->update(['revoked_at' => now()]);
        $this->get(route('members.show', $member))->assertOk()->assertSee('Generate New QR Code');
    }

    public function test_qr_history_migration_is_retry_safe_preserves_member_foreign_key_and_blocks_unsafe_rollback(): void
    {
        $migration = require database_path('migrations/2026_10_09_000010_allow_qr_code_history.php');
        $migration->up();

        $indexes = Schema::getIndexes('qr_codes');
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool =>
            ! $index['unique'] && ($index['columns'][0] ?? null) === 'member_id'
        ));
        $this->assertFalse(collect($indexes)->contains(fn (array $index): bool =>
            $index['unique'] && $index['columns'] === ['member_id']
        ));

        $foreignKeys = Schema::getForeignKeys('qr_codes');
        $this->assertTrue(collect($foreignKeys)->contains(fn (array $foreignKey): bool =>
            $foreignKey['columns'] === ['member_id']
            && $foreignKey['foreign_table'] === 'members'
            && $foreignKey['foreign_columns'] === ['id']
            && strtolower($foreignKey['on_delete']) === 'cascade'
        ));

        $member = $this->createMember();
        $staff = User::factory()->create();
        app(QrCodeService::class)->ensureFor($member);
        $member->qrCode()->update(['revoked_at' => now()]);
        app(QrCodeService::class)->replaceRevokedFor($member, $staff);

        try {
            $member->qrCodes()->create([
                'token_hash' => hash('sha256', 'second-active-code'),
                'generated_at' => now(),
                'generated_by' => $staff->id,
            ]);
            $this->fail('The database must reject a second active QR code for the same member.');
        } catch (QueryException) {
            $this->assertSame(1, QrCode::where('member_id', $member->id)->whereNull('revoked_at')->count());
        }

        try {
            $migration->down();
            $this->fail('Rollback must refuse to remove QR history when a member has multiple records.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('multiple records for a member', $exception->getMessage());
        }

        $this->assertDatabaseCount('qr_codes', 2);
        $this->assertFalse(collect(Schema::getIndexes('qr_codes'))->contains(fn (array $index): bool =>
            $index['unique'] && $index['columns'] === ['member_id']
        ));
        $this->assertTrue(collect(Schema::getForeignKeys('qr_codes'))->contains(fn (array $foreignKey): bool =>
            $foreignKey['columns'] === ['member_id'] && $foreignKey['foreign_table'] === 'members'
        ));
    }

    private function createMember(): Member
    {
        return Member::create([
            'member_number' => 'US-QR-REPLACE-01',
            'full_name' => 'Amina Otieno',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);
    }
}
