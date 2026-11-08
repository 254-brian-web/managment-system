<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\QrCode;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicMemberVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        config(['app.url' => 'https://members.unity.example']);
        config(['services.qr.public_hostname_file' => null]);
    }

    public function test_scan_shows_the_self_service_form_without_member_details_or_raw_token(): void
    {
        [$member, $token] = $this->memberWithQr();

        $response = $this->get(route('verification.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Verify membership')
            ->assertSee('Member number')
            ->assertSee('National ID')
            ->assertSee('Check status')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("form-action 'self'", (string) $response->headers->get('Content-Security-Policy'));

        foreach ([$member->full_name, $member->member_number, $member->national_id, $member->phone, $member->email, $token] as $privateValue) {
            $response->assertDontSee($privateValue);
        }
        $response->assertDontSee('documents')->assertDontSee('member_id')
            ->assertDontSee('Membership status:');
    }

    public function test_login_page_links_to_a_public_membership_scanner(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Check Membership Status')
            ->assertSee(route('membership.scanner'));
    }

    public function test_membership_status_page_is_public_and_displays_a_qr_code_and_direct_link(): void
    {
        $response = $this->get(route('membership.scanner'))
            ->assertOk()
            ->assertSee('Check Membership Status')
            ->assertSee('data:image/svg+xml;base64,')
            ->assertSee(route('membership.status.form'))
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        preg_match('/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'The page should contain an inline SVG QR image.');
        $svg = base64_decode($matches[1], true);
        $this->assertNotFalse($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString('UNITY_SACCO_MEMBER_V1:', $svg);

        $this->get(route('login'))
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_public_status_form_does_not_show_member_data_before_verification(): void
    {
        [$member] = $this->memberWithoutQr();

        $this->get(route('membership.status.form'))
            ->assertOk()
            ->assertSee('Member number')
            ->assertSee('National ID')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_public_status_form_shows_minimal_details_only_after_both_credentials_match(): void
    {
        [$member] = $this->memberWithQr();

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $response = $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Membership verified')
            ->assertSee('Membership status: <span class="public-status-badge status-active">Active</span>', false)
            ->assertSee('Full name: <strong>'.$member->full_name.'</strong>', false)
            ->assertSee('Member number: <strong>'.$member->member_number.'</strong>', false)
            ->assertSee('Membership date: <strong>'.$member->joined_at->format('d M Y').'</strong>', false)
            ->assertSee('View Membership Card')
            ->assertSee('Download Membership Card')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        preg_match_all('~href="([^\"]*/membership-status/card/\d+(?:/download)?\?[^\"]+)"~', $response->getContent(), $cardLinks);
        $this->assertCount(2, $cardLinks[1]);
        $viewUrl = html_entity_decode($cardLinks[1][0], ENT_QUOTES | ENT_HTML5);
        $downloadUrl = html_entity_decode($cardLinks[1][1], ENT_QUOTES | ENT_HTML5);
        $cardPage = $this->get($viewUrl)->assertOk()
            ->assertSee('membership-card-print', false)
            ->assertSee($member->full_name)
            ->assertSee($member->member_number)
            ->assertSee('Active')
            ->assertSee('data:image/svg+xml;base64,');
        $this->assertStringContainsString('no-store', (string) $cardPage->headers->get('Cache-Control'));
        foreach ([$member->national_id, $member->phone, $member->email] as $privateValue) {
            $cardPage->assertDontSee($privateValue);
        }
        preg_match('~href="([^\"]*/membership-status/card/\d+/download\?[^\"]+)"~', $cardPage->getContent(), $cardPageDownload);
        $this->assertNotEmpty($cardPageDownload[1] ?? null);
        $this->get(html_entity_decode($cardPageDownload[1], ENT_QUOTES | ENT_HTML5))->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $cardDownload = $this->get($downloadUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertSee('viewBox="0 0 856 540"', false)
            ->assertSee('>Active</text>', false);
        foreach ([$member->national_id, $member->phone, $member->email] as $privateValue) {
            $cardDownload->assertDontSee($privateValue);
        }

        foreach ([$member->national_id, $member->phone, $member->email] as $privateValue) {
            $response->assertDontSee($privateValue);
        }
        $response->assertDontSee('Registered by')->assertDontSee('Record created')->assertDontSee('Last updated')
            ->assertDontSee($member->national_id)->assertDontSee($member->phone)->assertDontSee($member->email);
    }

    public function test_successful_manual_verification_is_one_time_and_refresh_returns_to_blank_form(): void
    {
        [$member] = $this->memberWithQr();
        $response = $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $sessionVerification = session('public_member_status_flash');
        $this->assertSame($member->id, $sessionVerification['member_id']);
        $this->assertArrayNotHasKey('national_id', $sessionVerification);
        $this->assertArrayNotHasKey('member_number', $sessionVerification);
        $this->assertArrayHasKey('expires_at', $sessionVerification);
        $this->assertArrayNotHasKey('public_member_status_verification', session()->all());
        $response = $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Membership verified')->assertSee($member->full_name)
            ->assertSee('View Membership Card')->assertSee('Download Membership Card')
            ->assertDontSee($member->national_id);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('public_member_status_flash', session()->all());
        preg_match('~href="([^"]*/membership-status/card/\d+\?[^"]+)"~', $response->getContent(), $firstCardLink);
        $this->assertNotEmpty($firstCardLink[1] ?? null);

        $refreshed = $response;
        preg_match('~href="([^"]*/membership-status/card/\d+\?[^"]+)"~', $refreshed->getContent(), $refreshedCardLink);
        $this->assertSame(html_entity_decode($firstCardLink[1], ENT_QUOTES | ENT_HTML5), html_entity_decode($refreshedCardLink[1], ENT_QUOTES | ENT_HTML5));

        $cardPage = $this->get(html_entity_decode($refreshedCardLink[1], ENT_QUOTES | ENT_HTML5))->assertOk();
        $this->assertStringContainsString(route('membership.status.form'), $cardPage->getContent());
        $blank = $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Enter the member number and national ID')
            ->assertSee('Check status')->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)->assertDontSee($member->national_id);
        $this->assertStringContainsString('no-store', (string) $blank->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $blank->headers->get('Cache-Control'));
        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Enter the member number and national ID')
            ->assertDontSee($member->full_name);
    }

    public function test_public_verification_flash_expires_and_revoked_qr_is_not_displayed(): void
    {
        [$member] = $this->memberWithQr();
        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $this->travel(11)->minutes();
        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Check status')->assertDontSee('Membership verified')
            ->assertDontSee($member->full_name);
        $this->travelBack();

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));
        $member->qrCode()->update(['revoked_at' => now()]);
        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)->assertDontSee('Membership status:')
            ->assertDontSee('/membership-status/card/');
    }

    public function test_invalid_credentials_clear_a_previous_public_verification_session(): void
    {
        [$member] = $this->memberWithQr();
        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => '87654321',
        ])->assertOk()->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)->assertDontSee('Membership status:');
        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Check status')->assertDontSee($member->full_name);
    }

    public function test_public_card_urls_require_a_valid_signature_and_expire(): void
    {
        [$member] = $this->memberWithQr();

        $this->get('/membership-status/card/'.$member->id)->assertForbidden();

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));
        $response = $this->get(route('membership.status.form'))->assertOk();

        $expiredViewUrl = URL::temporarySignedRoute(
            'public.membership.card.show',
            now()->subMinute(),
            ['member' => $member],
        );
        $this->get($expiredViewUrl)->assertForbidden();
    }

    public function test_revoking_qr_after_credentials_are_verified_invalidates_public_card_links(): void
    {
        [$member] = $this->memberWithQr();
        $response = $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));
        $response = $this->get(route('membership.status.form'))->assertOk();
        preg_match_all('~href="([^\"]*/membership-status/card/\d+(?:/download)?\?[^\"]+)"~', $response->getContent(), $cardLinks);
        $this->assertCount(2, $cardLinks[1]);

        $member->qrCode()->update(['revoked_at' => now()]);
        foreach ($cardLinks[1] as $link) {
            $this->get(html_entity_decode($link, ENT_QUOTES | ENT_HTML5))->assertNotFound();
        }
    }

    public function test_public_membership_card_uses_current_database_status(): void
    {
        [$member] = $this->memberWithQr();
        $member->update(['status' => 'inactive']);
        $response = $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));
        $response = $this->get(route('membership.status.form'))->assertOk()->assertSee('status-inactive');
        preg_match('~href="([^\"]*/membership-status/card/\d+\?[^\"]+)"~', $response->getContent(), $cardLink);
        $this->assertNotEmpty($cardLink[1] ?? null);

        $this->get(html_entity_decode($cardLink[1], ENT_QUOTES | ENT_HTML5))
            ->assertOk()
            ->assertSee('status-inactive')
            ->assertSee('Inactive');
    }

    public function test_public_status_form_shows_current_inactive_status_after_matching_credentials(): void
    {
        [$member] = $this->memberWithQr();
        $member->update(['status' => 'inactive']);

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Membership status: <span class="public-status-badge status-inactive">Inactive</span>', false)
            ->assertDontSee($member->national_id);
    }

    public function test_public_status_form_rejects_mismatched_or_unknown_credentials_without_member_data(): void
    {
        [$member] = $this->memberWithQr();

        foreach ([
            ['member_number' => $member->member_number, 'national_id' => '87654321'],
            ['member_number' => 'US-UNKNOWN', 'national_id' => $member->national_id],
        ] as $details) {
            $this->post(route('membership.status.submit'), $details)
                ->assertOk()
                ->assertSee('We could not verify these details. Check them and try again.')
                ->assertDontSee($member->full_name)
                ->assertDontSee($member->member_number)
                ->assertDontSee('Membership status:')
                ->assertDontSee('/membership-status/card/');
        }
    }

    public function test_public_status_form_rejects_credentials_when_qr_code_is_revoked(): void
    {
        [$member] = $this->memberWithQr();
        $member->qrCode()->update(['revoked_at' => now()]);

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:')
            ->assertDontSee('View Membership Card')
            ->assertDontSee('Download Membership Card')
            ->assertDontSee('/membership-status/card/');
    }

    public function test_public_status_form_rejects_credentials_when_all_qr_history_is_revoked(): void
    {
        [$member] = $this->memberWithQr();
        $service = app(QrCodeService::class);

        $member->qrCode()->update(['revoked_at' => now()]);
        $replacement = $service->replaceRevokedFor($member);
        $replacement->update(['revoked_at' => now()]);

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_public_status_form_allows_verification_after_active_qr_replacement(): void
    {
        [$member] = $this->memberWithQr();
        $service = app(QrCodeService::class);

        $oldQr = $member->qrCode()->firstOrFail();
        $oldQr->update(['revoked_at' => now()]);
        $replacement = $service->replaceRevokedFor($member);

        $this->post(route('membership.status.submit'), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])->assertRedirect(route('membership.status.form'));

        $this->get(route('membership.status.form'))->assertOk()
            ->assertSee('Membership verified')
            ->assertSee('Membership status: <span class="public-status-badge status-active">Active</span>', false)
            ->assertSee('Full name: <strong>'.$member->full_name.'</strong>', false);

        $this->assertNotNull($oldQr->fresh()->revoked_at);
        $this->assertNull($replacement->fresh()->revoked_at);
        $this->assertSame(1, $member->qrCodes()->whereNull('revoked_at')->count());
    }

    public function test_public_status_form_validates_required_fields_and_national_id_format(): void
    {
        $this->post(route('membership.status.submit'), [
            'member_number' => '',
            'national_id' => '123456789',
        ])->assertStatus(422)
            ->assertSee('Enter your member number.')
            ->assertSee('Enter a 7 or 8 digit national ID.')
            ->assertDontSee('Membership status:');
    }

    public function test_matching_details_verify_the_member_and_show_only_minimal_result(): void
    {
        [$member, $token] = $this->memberWithQr();

        $response = $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => '  '.$member->member_number." \t",
            'national_id' => '  '.$member->national_id.' ',
        ])->assertOk()->assertSee('Membership verified')
            ->assertSee('Membership status: <span class="status-badge status-active">Active</span>', false)
            ->assertSee('Member name: <strong>'.$member->full_name.'</strong>', false)
            ->assertSee('Member number: <strong>'.$member->member_number.'</strong>', false)
            ->assertSee('Membership date: <strong>'.$member->joined_at->format('d M Y').'</strong>', false);

        foreach ([$member->national_id, $member->phone, $member->email, $token] as $privateValue) {
            $response->assertDontSee($privateValue);
        }
        $response->assertDontSee('Check status')->assertDontSee('member_id')->assertDontSee('token_hash')
            ->assertDontSee('Registered by')->assertDontSee('Record created')->assertDontSee('Last updated');
    }

    public function test_invalid_token_shows_generic_invalid_result_without_membership_status(): void
    {
        [$member] = $this->memberWithQr();
        $invalidToken = str_repeat('a', 64);

        $this->get(route('verification.show', ['token' => $invalidToken]))
            ->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');

        $response = $this->post(route('verification.submit', ['token' => str_repeat('a', 64)]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])
            ->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee('Membership status:');

        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_mismatched_details_return_the_same_generic_failure_without_member_data(): void
    {
        [$member, $token] = $this->memberWithQr();

        $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => 'US-9999',
            'national_id' => '87654321',
        ])->assertOk()
            ->assertSee('We could not verify these details. Check them and try again.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_revoked_token_shows_revocation_notice_without_member_details_or_status(): void
    {
        [$member, $token] = $this->memberWithQr();
        $member->qrCode()->update(['revoked_at' => now()]);

        $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])
            ->assertOk()
            ->assertSee('This QR code has been revoked and is no longer valid.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->member_number)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_valid_token_reports_current_inactive_membership_status(): void
    {
        [$member, $token] = $this->memberWithQr();
        $member->update(['status' => 'inactive']);

        $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => $member->member_number,
            'national_id' => $member->national_id,
        ])
            ->assertOk()->assertSee('Membership verified')
            ->assertSee('Membership status: <span class="status-badge status-inactive">Inactive</span>', false)
            ->assertDontSee($member->national_id);
    }

    public function test_required_field_validation_does_not_echo_submitted_personal_data(): void
    {
        [$member, $token] = $this->memberWithQr();

        $this->post(route('verification.submit', ['token' => $token]), [
            'member_number' => '',
            'national_id' => '',
        ])->assertStatus(422)
            ->assertSee('Enter your member number.')
            ->assertSee('Enter your national ID.')
            ->assertDontSee($member->full_name)
            ->assertDontSee($member->national_id)
            ->assertDontSee('Membership status:');
    }

    public function test_public_verification_route_is_rate_limited(): void
    {
        $uri = route('verification.show', ['token' => str_repeat('b', 64)], false);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->get($uri)->assertOk();
        }

        $this->get($uri)->assertTooManyRequests();
    }

    public function test_verification_form_submission_is_rate_limited(): void
    {
        [$member, $token] = $this->memberWithQr();
        $uri = route('verification.submit', ['token' => $token], false);
        $details = ['member_number' => 'US-9999', 'national_id' => '87654321'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post($uri, $details)->assertOk();
        }

        $this->post($uri, $details)->assertTooManyRequests();
    }

    public function test_malformed_tokens_do_not_reach_the_verification_page(): void
    {
        $this->get('/verify/not-a-token')->assertNotFound();
    }

    public function test_qr_payload_is_the_absolute_configured_verification_url(): void
    {
        config(['app.url' => 'https://members.unity.example/']);
        [$member, $token] = $this->memberWithQr();

        $expected = 'https://members.unity.example/verify/'.$token;

        $this->assertSame($expected, app(QrCodeService::class)->verificationUrlFor($member));
        $svg = app(QrCodeService::class)->svgFor($member);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString('UNITY_SACCO_MEMBER_V1:', $svg);
    }

    private function memberWithQr(): array
    {
        $member = Member::create([
            'member_number' => 'US-VERIFY-01',
            'full_name' => 'Private Member Name',
            'national_id' => '12345678',
            'phone' => '0712345678',
            'email' => 'private.member@example.test',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);

        app(QrCodeService::class)->ensureFor($member);
        $token = hash_hmac('sha256', 'unity-sacco-member:'.$member->id, str_repeat('k', 32));

        return [$member, $token];
    }

    private function memberWithoutQr(): array
    {
        $member = Member::create([
            'member_number' => 'US-PUBLIC-STATUS-01',
            'full_name' => 'Public Status Member',
            'national_id' => '23456789',
            'phone' => '0712345678',
            'email' => 'status.member@example.test',
            'joined_at' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);

        return [$member];
    }
}
