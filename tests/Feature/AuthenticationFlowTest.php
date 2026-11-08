<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_and_staff_registration_page_are_public(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertSee('Register as staff')->assertSee('Forgot Password?')
            ->assertSee('Email Address')->assertSee('type="email"', false)->assertDontSee('username');
        $this->get('/staff/register')->assertOk()->assertSee('Request staff access')->assertDontSee('username');
    }

    public function test_password_reset_request_uses_registered_email_for_account_with_null_username(): void
    {
        Notification::fake();
        $user = User::factory()->create(['username' => null, 'email' => 'reset@example.com']);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertDontSee('name="username"', false)
            ->assertSee('name="email"', false);
        $this->post(route('password.email'), ['email' => 'RESET@example.com'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If the email address matches an account, a password reset link will be sent.');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', 'If the email address matches an account, a password reset link will be sent.');
        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        $this->assertSame(1440, config('auth.passwords.users.expire'));
        $this->assertSame(60, config('auth.passwords.users.throttle'));
        $storedToken = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotSame($token, $storedToken);
        $this->assertTrue(Hash::check($token, $storedToken));
    }

    public function test_password_reset_request_does_not_disclose_unknown_email_addresses(): void
    {
        Notification::fake();
        $knownUser = User::factory()->create(['username' => null, 'email' => 'known@example.com']);
        $genericStatus = 'If the email address matches an account, a password reset link will be sent.';

        $knownResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $knownUser->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', $genericStatus);
        Notification::assertSentTo($knownUser, ResetPassword::class);

        $unknownResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', $genericStatus);

        $this->assertSame($knownResponse->getSession()->get('status'), $unknownResponse->getSession()->get('status'));
        Notification::assertSentToTimes($knownUser, ResetPassword::class, 1);
    }

    public function test_approved_staff_can_sign_in_with_the_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'username' => 'approved.reset',
            'email' => 'approved-reset@example.com',
            'role' => 'staff',
            'status' => 'active',
            'password' => 'Old password 2026',
        ]);
        $token = null;

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New secure password 2026',
            'password_confirmation' => 'New secure password 2026',
        ])->assertRedirect(route('login'));

        $this->post('/login', ['login' => $user->email, 'password' => 'New secure password 2026'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_reset_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('password.email'), ['email' => 'unknown@example.com'])
                ->assertRedirect();
        }

        $this->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertTooManyRequests();
    }

    public function test_valid_reset_token_changes_password_without_changing_account_approval(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'username' => 'pending.reset',
            'email' => 'pending-reset@example.com',
            'role' => 'staff',
            'status' => 'pending',
            'password' => 'Old password 2026',
        ]);
        $token = null;

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $resetForm = $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Choose a new password');
        $cacheControl = strtolower((string) $resetForm->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('max-age=0', $cacheControl);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New secure password 2026',
            'password_confirmation' => 'New secure password 2026',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your password has been reset. You can now sign in.');

        $user->refresh();
        $this->assertTrue(Hash::check('New secure password 2026', $user->password));
        $this->assertFalse(Hash::check('Old password 2026', $user->password));
        $this->assertSame('staff', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertGuest();

        $this->post('/login', ['login' => $user->email, 'password' => 'New secure password 2026'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Another secure password 2026',
            'password_confirmation' => 'Another secure password 2026',
        ])->assertSessionHasErrors('email');
    }

    public function test_password_reset_rejects_invalid_tokens_short_passwords_and_confirmation_mismatches(): void
    {
        $user = User::factory()->create(['email' => 'invalid-reset@example.com', 'password' => 'Old password 2026']);

        $invalidTokenResponse = $this->from(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => 'New secure password 2026',
                'password_confirmation' => 'New secure password 2026',
            ])->assertRedirect()->assertSessionHasErrors('email');

        $unknownUserResponse = $this->from(route('password.reset', ['token' => 'invalid-token', 'email' => 'unknown-reset@example.com']))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => 'unknown-reset@example.com',
                'password' => 'New secure password 2026',
                'password_confirmation' => 'New secure password 2026',
            ])->assertRedirect()->assertSessionHasErrors('email');

        $this->assertSame(
            $invalidTokenResponse->getSession()->get('errors')->first('email'),
            $unknownUserResponse->getSession()->get('errors')->first('email'),
        );

        $this->from(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => 'short',
                'password_confirmation' => 'different',
            ])->assertRedirect()->assertSessionHasErrors(['password']);

        $this->assertTrue(Hash::check('Old password 2026', $user->fresh()->password));
    }

    public function test_expired_password_reset_token_cannot_change_the_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['username' => 'expired.reset', 'email' => 'expired-reset@example.com', 'password' => 'Old password 2026']);
        $token = null;

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->travel(1441)->minutes();
        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'New secure password 2026',
                'password_confirmation' => 'New secure password 2026',
            ])->assertRedirect()->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('Old password 2026', $user->fresh()->password));
    }

    public function test_staff_signup_creates_a_pending_staff_account(): void
    {
        $this->post('/staff/register', [
            'name' => 'Achieng Staff',
            'email' => 'ACHieng@example.com',
            'phone' => '0712345678',
            'password' => 'A secure password 2026',
            'password_confirmation' => 'A secure password 2026',
        ])->assertRedirect('/login')->assertSessionHas('status', 'Your request was submitted. An administrator must approve your account before you can access member records.');

        $user = User::where('email', 'achieng@example.com')->firstOrFail();
        $this->assertNotNull($user->id);
        $this->assertSame('staff', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertTrue(Hash::check('A secure password 2026', $user->password));
        $this->assertNotSame('A secure password 2026', $user->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.registration_requested']);
    }

    public function test_staff_signup_accepts_local_and_international_kenyan_07_and_01_numbers(): void
    {
        $numbers = ['0712345678', '0112345678', '+254712345678', '+254112345678', '254712345678', '254112345678'];

        foreach ($numbers as $index => $phone) {
            $email = "staff-phone-{$index}@example.test";
            $this->post('/staff/register', [
                'name' => "Staff Phone {$index}", 'email' => $email, 'phone' => $phone,
                'password' => 'A secure password 2026', 'password_confirmation' => 'A secure password 2026',
            ])->assertRedirect('/login')->assertSessionHasNoErrors();

            $this->assertDatabaseHas('users', ['email' => $email, 'phone' => $phone, 'role' => 'staff', 'status' => 'pending']);
        }
    }

    public function test_staff_signup_rejects_unsupported_kenyan_phone_prefixes_and_lengths(): void
    {
        foreach (['0812345678', '071234567', '07123456789', '+254812345678', '+2541123456789'] as $index => $phone) {
            $this->from('/staff/register')->post('/staff/register', [
                'name' => "Invalid Staff {$index}", 'email' => "invalid-phone-{$index}@example.test", 'phone' => $phone,
                'password' => 'A secure password 2026', 'password_confirmation' => 'A secure password 2026',
            ])->assertRedirect('/staff/register')->assertSessionHasErrors('phone');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_signup_rejects_duplicate_email_without_disclosing_the_existing_account(): void
    {
        User::factory()->create(['email' => 'used@example.com']);

        $this->from('/staff/register')->post('/staff/register', [
            'name' => 'Another Staff', 'email' => 'USED@example.com', 'phone' => '0712345678',
            'password' => 'A secure password 2026', 'password_confirmation' => 'A secure password 2026',
        ])->assertRedirect('/staff/register')->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_ignores_attempts_to_set_privileged_fields(): void
    {
        $this->post('/staff/register', [
            'name' => 'Escalation Attempt', 'email' => 'attempt@example.com', 'phone' => '0712345678',
            'password' => 'A secure password 2026', 'password_confirmation' => 'A secure password 2026',
            'role' => 'admin', 'status' => 'active', 'approved_by' => 1, 'approved_at' => now()->toISOString(),
        ])->assertRedirect('/login');

        $user = User::where('email', 'attempt@example.com')->firstOrFail();
        $this->assertSame('staff', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertNull($user->approved_by);
        $this->assertNull($user->approved_at);
    }

    public function test_pending_staff_with_correct_password_cannot_sign_in_until_approved(): void
    {
        $pending = User::factory()->create(['status' => 'pending', 'password' => 'Staff password 2026']);

        $this->post('/login', ['login' => $pending->email, 'password' => 'Staff password 2026'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.blocked', 'user_id' => $pending->id]);
    }

    public function test_pending_staff_are_denied_member_and_import_pages(): void
    {
        $pending = User::factory()->create(['status' => 'pending']);
        $member = Member::create(['member_number' => 'US-PENDING-1']);

        $this->actingAs($pending)->get('/members')->assertForbidden();
        $this->actingAs($pending)->get('/members/import')->assertForbidden();
        $this->actingAs($pending)->get('/staff/dashboard')->assertForbidden();
        $this->actingAs($pending)->get(route('members.qr.show', $member))->assertForbidden();
        $this->actingAs($pending)->post(route('members.qr.generate', $member))->assertForbidden();
        $this->actingAs($pending)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($pending)->post(route('admin.staff.approve', User::factory()->create(['status' => 'pending'])))->assertForbidden();
    }

    public function test_administrator_can_approve_pending_staff_and_action_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pending = User::factory()->create(['status' => 'pending']);

        $this->actingAs($admin)->get(route('admin.staff.index'))->assertOk()->assertSee($pending->email);
        $this->actingAs($admin)->post(route('admin.staff.approve', $pending))->assertRedirect(route('admin.staff.index'));

        $this->assertSame('active', $pending->fresh()->status);
        $this->assertSame($admin->id, $pending->fresh()->approved_by);
        $this->assertNotNull($pending->fresh()->approved_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.account_approved', 'user_id' => $admin->id, 'record_id' => $pending->id]);
    }

    public function test_non_administrators_cannot_view_or_approve_staff_accounts(): void
    {
        $staff = User::factory()->create();
        $pending = User::factory()->create(['status' => 'pending']);

        $this->actingAs($staff)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.staff.approve', $pending))->assertForbidden();
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_staff_signup_rejects_invalid_phone_and_short_password(): void
    {
        $this->from('/staff/register')->post('/staff/register', [
            'name' => 'Bad Input',
            'email' => 'bad@example.com',
            'phone' => '123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertRedirect('/staff/register')->assertSessionHasErrors(['phone', 'password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_approved_staff_can_sign_in_and_open_only_staff_dashboard(): void
    {
        $staff = User::factory()->create(['email' => 'staff@example.com', 'password' => 'Staff password 2026']);

        $this->post('/login', ['login' => $staff->email, 'password' => 'Staff password 2026'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertRedirect('/staff/dashboard');
        $this->get('/staff/dashboard')->assertOk()->assertSee('Staff Dashboard');
        $this->get('/admin/dashboard')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.succeeded', 'user_id' => $staff->id]);
    }

    public function test_expired_authenticated_session_is_invalidated_and_shows_timeout_notice(): void
    {
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)
            ->withSession(['_last_authenticated_activity' => now()->subMinutes(31)->timestamp])
            ->get('/members')
            ->assertRedirect(route('login'))
            ->assertSessionHas('timeout_notice', 'Your session has timed out. Please log in again.');

        $this->assertStringContainsString('no-store', strtolower((string) $response->headers->get('Cache-Control')));

        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('Your session has timed out. Please log in again.');
    }

    public function test_expired_session_returns_json_for_json_requests(): void
    {
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)
            ->withSession(['_last_authenticated_activity' => now()->subMinutes(31)->timestamp])
            ->getJson('/members')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Your session has timed out. Please log in again.']);

        $this->assertStringContainsString('no-store', strtolower((string) $response->headers->get('Cache-Control')));

        $this->assertGuest();
    }

    public function test_unauthenticated_direct_request_cannot_access_protected_data(): void
    {
        $this->get('/members')
            ->assertRedirect(route('login'))
            ->assertSessionMissing('timeout_notice');
    }

    public function test_authenticated_pages_are_not_cached_and_keep_alive_uses_existing_session(): void
    {
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)->get('/staff/dashboard')
            ->assertOk();

        $this->assertStringContainsString('no-store', strtolower((string) $response->headers->get('Cache-Control')));

        $this->postJson('/session/keep-alive')
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_session_status_confirms_authentication_without_refreshing_inactivity_clock(): void
    {
        $staff = User::factory()->create();
        $lastActivity = now()->subMinutes(12)->timestamp;

        $this->actingAs($staff)
            ->withSession(['_last_authenticated_activity' => $lastActivity])
            ->getJson('/session/status')
            ->assertOk()
            ->assertExactJson(['authenticated' => true]);

        $this->assertSame($lastActivity, session('_last_authenticated_activity'));
    }

    public function test_session_status_rejects_expired_and_unauthenticated_sessions(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)
            ->withSession(['_last_authenticated_activity' => now()->subMinutes(31)->timestamp])
            ->getJson('/session/status')
            ->assertUnauthorized()
            ->assertExactJson([
                'authenticated' => false,
                'timed_out' => true,
                'message' => 'Your session has timed out. Please log in again.',
            ]);

        $this->assertGuest();

        $this->getJson('/session/status')
            ->assertUnauthorized()
            ->assertExactJson([
                'authenticated' => false,
                'timed_out' => false,
                'message' => 'Your sign-in is no longer active. Please log in again.',
            ]);
    }

    public function test_marker_shaped_cookie_does_not_authenticate_a_session(): void
    {
        $this->withCredentials()->withCookie('unity_sacco_authenticated', '1')
            ->getJson('/session/status')
            ->assertUnauthorized()
            ->assertJsonPath('authenticated', false)
            ->assertJsonPath('timed_out', true);

        $this->assertGuest();
    }

    public function test_restored_authentication_without_an_activity_clock_is_rejected_with_marker_cookie(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)
            ->withCredentials()
            ->withCookie('unity_sacco_authenticated', '1')
            ->getJson('/session/status')
            ->assertUnauthorized()
            ->assertExactJson([
                'authenticated' => false,
                'timed_out' => true,
                'message' => 'Your session has timed out. Please log in again.',
            ]);

        $this->assertGuest();
    }

    public function test_login_rotates_session_id_and_keeps_timeout_and_validation_messages_distinct(): void
    {
        $staff = User::factory()->create(['password' => 'Staff password 2026']);
        $this->get('/login');
        $sessionIdBeforeLogin = app('session')->getId();

        $this->post('/login', ['login' => $staff->email, 'password' => 'Staff password 2026'])
            ->assertRedirect('/dashboard');

        $this->assertNotSame($sessionIdBeforeLogin, app('session')->getId());
        auth()->logout();
        $errors = (new \Illuminate\Support\ViewErrorBag())->put(
            'default',
            new \Illuminate\Support\MessageBag(['login' => 'These sign-in details could not be verified.']),
        );

        $this->withSession([
            'timeout_notice' => 'Your session has timed out. Please log in again.',
            'errors' => $errors,
        ])
            ->get('/login')->assertOk()
            ->assertSee('Your session has timed out. Please log in again.')
            ->assertSee('These sign-in details could not be verified.');
    }

    public function test_authenticated_layout_contains_accessible_back_prompt_actions(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)->get('/staff/dashboard')
            ->assertOk()
            ->assertSee('data-session-dialog', false)
            ->assertSee('You are still logged in to Unity SACCO. Do you want to log out?')
            ->assertSee('data-session-cancel', false)
            ->assertSee('data-session-logout', false)
            ->assertSee('data-session-continue', false);
    }

    public function test_administrator_can_open_only_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);

        $this->actingAs($admin)->get('/dashboard')->assertRedirect('/admin/dashboard');
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertSee('Admin Dashboard');
        $this->actingAs($admin)->get('/staff/dashboard')->assertForbidden();
    }

    public function test_user_can_sign_in_with_username(): void
    {
        $staff = User::factory()->create(['username' => 'sacco.staff']);

        $this->post('/login', ['login' => 'SACCO.STAFF', 'password' => 'password'])
            ->assertRedirect('/dashboard');
    }

    public function test_pending_staff_can_only_see_their_pending_status(): void
    {
        $pending = User::factory()->create(['status' => 'pending']);

        $this->actingAs($pending)->get('/dashboard')->assertOk()->assertSee('awaiting approval')->assertDontSee('nav-link">Members');
        $this->actingAs($pending)->get('/staff/dashboard')->assertForbidden();
        $this->actingAs($pending)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_five_failed_sign_ins_temporarily_lock_the_known_account(): void
    {
        $user = User::factory()->create(['email' => 'locked@example.com']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['login' => $user->email, 'password' => 'incorrect password'])
                ->assertSessionHasErrors('login');
        }

        $this->assertNotNull($user->fresh()->locked_until);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.account_locked', 'user_id' => $user->id]);
        $this->post('/login', ['login' => $user->email, 'password' => 'password'])->assertSessionHasErrors('login');
    }

    public function test_logout_invalidates_the_session_and_writes_an_audit_event(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['logout_probe' => 'present'])
            ->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionMissing('logout_probe');

        $this->assertGuest();
        $response->assertCookieExpired('unity_sacco_authenticated');
        $this->assertDatabaseHas('audit_logs', ['action' => 'logout', 'user_id' => $user->id]);
    }

    public function test_login_response_has_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_session_cookie_is_secure_only_for_https_from_the_trusted_local_proxy(): void
    {
        config(['session.secure' => null]);

        $localResponse = $this->get('http://127.0.0.1/login')->assertOk();
        $localCookie = collect($localResponse->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($localCookie);
        $this->assertFalse($localCookie->isSecure());

        $proxiedResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->get('http://127.0.0.1/login')->assertOk();
        $proxiedCookie = collect($proxiedResponse->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($proxiedCookie);
        $this->assertTrue($proxiedCookie->isSecure());

        $untrustedResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->get('http://127.0.0.1/login')->assertOk();
        $untrustedCookie = collect($untrustedResponse->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($untrustedCookie);
        $this->assertFalse($untrustedCookie->isSecure());
    }
}
