<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_and_staff_registration_page_are_public(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertSee('Register as staff');
        $this->get('/staff/register')->assertOk()->assertSee('Request staff access');
    }

    public function test_staff_signup_creates_a_pending_staff_account(): void
    {
        $this->post('/staff/register', [
            'name' => 'Achieng Staff',
            'email' => 'ACHieng@example.com',
            'phone' => '0712345678',
            'password' => 'A secure password 2026',
            'password_confirmation' => 'A secure password 2026',
        ])->assertRedirect('/login');

        $user = User::where('email', 'achieng@example.com')->firstOrFail();
        $this->assertSame('staff', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertTrue(Hash::check('A secure password 2026', $user->password));
        $this->assertNotSame('A secure password 2026', $user->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.registration_requested']);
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
