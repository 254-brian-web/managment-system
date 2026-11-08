<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberCardTest extends TestCase
{
    use RefreshDatabase;

    private int $memberSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
        config(['app.url' => 'https://members.unity.example']);
    }

    public function test_approved_staff_can_view_the_print_ready_card_without_private_member_fields(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);

        $this->actingAs($staff)->get(route('members.card.show', $member))
            ->assertOk()
            ->assertSee('membership-card-print')
            ->assertSee('data-print-card', false)
            ->assertSee('MEMBER NUMBER')
            ->assertSee($member->member_number)
            ->assertSee('Active')
            ->assertSee(route('members.qr.show', $member), false)
            ->assertDontSee($member->national_id)
            ->assertDontSee($member->phone)
            ->assertDontSee($member->email);
    }

    public function test_membership_card_routes_require_an_approved_authorized_user(): void
    {
        $member = $this->memberWithQr();

        $this->get(route('members.card.show', $member))->assertRedirect(route('login'));
        $this->get(route('members.card.download', $member))->assertRedirect(route('login'));

        $pending = User::factory()->create(['status' => 'pending', 'approved_at' => null]);
        $this->actingAs($pending)->get(route('members.card.show', $member))->assertForbidden();

        $unauthorized = User::factory()->create(['role' => 'auditor']);
        $this->actingAs($unauthorized)->get(route('members.card.download', $member))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('members.card.show', $member))->assertOk();
        $this->get(route('members.card.download', $member))->assertOk();
    }

    public function test_missing_or_revoked_qr_is_not_shown_as_a_downloadable_card(): void
    {
        $staff = User::factory()->create();
        $memberWithoutQr = $this->memberWithQr($staff, false);

        $this->actingAs($staff)->get(route('members.card.show', $memberWithoutQr))
            ->assertOk()
            ->assertSee('Card QR code unavailable')
            ->assertDontSee('data-print-card', false)
            ->assertDontSee(route('members.card.download', $memberWithoutQr), false);
        $this->get(route('members.card.download', $memberWithoutQr))->assertNotFound();

        $revoked = $this->memberWithQr($staff);
        $revoked->qrCode()->update(['revoked_at' => now()]);
        $this->get(route('members.card.show', $revoked))->assertOk()->assertSee('Card QR code unavailable');
        $this->get(route('members.card.download', $revoked))->assertNotFound();
    }

    public function test_card_uses_the_members_current_inactive_status(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);
        $member->update(['status' => 'inactive']);

        $this->actingAs($staff)->get(route('members.card.show', $member))
            ->assertOk()->assertSee('Inactive');
        $this->get(route('members.card.download', $member))
            ->assertOk()->assertSee('>Inactive</text>', false);
    }

    public function test_long_and_missing_names_do_not_break_the_downloaded_card_layout(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);
        $longName = str_repeat('W', 255);
        $member->update(['full_name' => $longName]);

        $content = $this->actingAs($staff)->get(route('members.card.download', $member))
            ->assertOk()->getContent();
        $this->assertSame(9, preg_match_all('/<text x="72" y="[0-9]+" fill="#ffffff" font-family="Arial, sans-serif" font-size="15" font-weight="700">/', $content));
        $this->assertStringContainsString(str_repeat('W', 30), $content);

        $member->update(['full_name' => null]);
        $this->get(route('members.card.download', $member))->assertOk()->assertSee('Name unavailable');
    }

    public function test_print_action_is_backed_by_native_print_script_and_card_only_print_styles(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);

        $this->actingAs($staff)->get(route('members.card.show', $member))
            ->assertOk()->assertSee('data-print-card', false);

        $script = file_get_contents(public_path('js/app.js'));
        $styles = file_get_contents(public_path('css/app.css'));
        $this->assertIsString($script);
        $this->assertStringContainsString("document.querySelector('[data-print-card]')?.addEventListener('click', () => window.print());", $script);
        $this->assertIsString($styles);
        $this->assertStringContainsString('@media print', $styles);
        $this->assertStringContainsString('85.6mm 54mm', $styles);
        $this->assertStringContainsString('body * { visibility: hidden !important; }', $styles);
    }

    public function test_svg_download_escapes_text_embeds_the_existing_qr_and_preserves_qr_state(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);
        $member->update(['full_name' => '<svg onload="alert(1)"> A & B </svg>']);
        $qr = $member->qrCode()->firstOrFail();
        $originalHash = $qr->token_hash;
        $originalGeneratedAt = $qr->generated_at->toDateTimeString();

        $response = $this->actingAs($staff)->get(route('members.card.download', $member));
        $response->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="unity-sacco-membership-card.svg"')
            ->assertSee('viewBox="0 0 856 540"', false)
            ->assertSee('&lt;svg onload=&quot;alert(1)&quot;&gt; A &amp; B &lt;/svg&gt;', false)
            ->assertDontSee('<svg onload="alert(1)">', false)
            ->assertDontSee($member->national_id);

        $cacheControl = strtolower($response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('max-age=0', $cacheControl);

        $qrSvg = app(\App\Services\QrCodeService::class)->svgFor($member);
        $this->assertSame(1, preg_match(
            '/\A<\?xml\b[^?]*\?>\s*<svg\b[^>]*>(.*)<\/svg>\s*\z/s',
            $qrSvg,
            $qrMatches
        ));
        $this->assertStringContainsString(
            '<svg x="570" y="150" width="220" height="220" viewBox="0 0 280 280"',
            $response->getContent()
        );
        $this->assertStringContainsString($qrMatches[1], $response->getContent());
        $this->assertStringContainsString('<path fill-rule="evenodd" d="', $response->getContent());
        $this->assertStringNotContainsString('data:image/svg+xml;base64,', $response->getContent());

        $this->assertSame($originalHash, $qr->fresh()->token_hash);
        $this->assertSame($originalGeneratedAt, $qr->fresh()->generated_at->toDateTimeString());
        $this->assertNull($qr->fresh()->revoked_at);
        $this->assertDatabaseCount('qr_codes', 1);
    }

    public function test_card_screen_and_download_do_not_generate_or_rotate_qr_credentials(): void
    {
        $staff = User::factory()->create();
        $member = $this->memberWithQr($staff);
        $qr = $member->qrCode()->firstOrFail();
        $originalHash = $qr->token_hash;
        $originalGeneratedAt = $qr->generated_at->toDateTimeString();

        $this->actingAs($staff)->get(route('members.card.show', $member))->assertOk();
        $this->get(route('members.card.download', $member))->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'member.card_downloaded',
            'record_id' => $member->id,
        ]);

        $this->assertDatabaseCount('qr_codes', 1);
        $this->assertSame($originalHash, $qr->fresh()->token_hash);
        $this->assertSame($originalGeneratedAt, $qr->fresh()->generated_at->toDateTimeString());
        $this->assertNull($qr->fresh()->revoked_at);
    }

    private function memberWithQr(?User $issuer = null, bool $withQr = true): Member
    {
        $sequence = ++$this->memberSequence;
        $member = Member::create([
            'member_number' => sprintf('US-CARD-%02d', $sequence),
            'full_name' => 'Fictional Card Member',
            'national_id' => (string) (12345670 + $sequence),
            'phone' => '0712345678',
            'email' => sprintf('card.member.%02d@example.test', $sequence),
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);

        if ($withQr) {
            app(\App\Services\QrCodeService::class)->ensureFor($member, $issuer);
        }

        return $member;
    }
}
