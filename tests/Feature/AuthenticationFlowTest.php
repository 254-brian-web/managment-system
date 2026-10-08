<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_and_staff_registration_page_are_public(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back');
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
        $this->assertNotSame('A secure password 2026', $user->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.registration_requested']);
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

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'logout', 'user_id' => $user->id]);
    }

    public function test_login_response_has_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
