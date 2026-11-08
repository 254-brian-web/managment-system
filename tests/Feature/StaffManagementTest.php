<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_search_filter_and_view_staff_profiles_without_credentials(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Directory Admin']);
        $staff = User::factory()->create([
            'name' => 'Samira Example', 'username' => 'samira.staff', 'email' => 'samira@example.test',
            'phone' => '0712345678', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);
        $other = User::factory()->create(['name' => 'Other Person', 'email' => 'other@example.test']);

        $this->actingAs($admin)->get(route('admin.staff.index', ['search' => 'samira@example.test', 'status' => 'active']))
            ->assertOk()->assertSee('Samira Example')->assertSee('samira@example.test')
            ->assertSee('Directory Admin')->assertDontSee('other@example.test')->assertDontSee('Username')->assertDontSee('samira.staff');

        $this->actingAs($admin)->get(route('admin.staff.show', $staff))
            ->assertOk()->assertSee('samira@example.test')->assertSee('Account and approval history')
            ->assertSee('Edit details')->assertDontSee('Username')->assertDontSee('samira.staff')
            ->assertDontSee($staff->password)->assertDontSee($staff->remember_token ?? 'REMEMBER_TOKEN_VALUE');
    }

    public function test_staff_status_filter_offers_active_pending_and_inactive_but_not_suspended(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('admin.staff.index'))->assertOk();
        $response->assertSee('<option value="pending"', false)
            ->assertSee('<option value="active"', false)
            ->assertSee('<option value="inactive"', false)
            ->assertDontSee('<option value="suspended"', false);

        $this->actingAs($admin)->get(route('admin.staff.index', ['status' => 'suspended']))
            ->assertSessionHasErrors('status');
    }

    public function test_administrator_can_edit_staff_contact_details_without_changing_role_or_account_state(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create([
            'role' => 'staff', 'status' => 'active', 'approved_by' => $admin->id, 'approved_at' => now(),
            'name' => 'Original Staff', 'email' => 'original@example.test', 'phone' => '0712345678',
        ]);

        $this->actingAs($admin)->get(route('admin.staff.edit', $staff))
            ->assertOk()->assertSee('Edit staff account')->assertSee('Role: Staff')
            ->assertDontSee('username')->assertDontSee('name="role"', false)->assertDontSee('name="status"', false);

        $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
            'name' => 'Updated Staff', 'email' => ' UPDATED@example.test ', 'phone' => '+254712345678',
            'role' => 'admin', 'status' => 'inactive', 'approved_at' => null, 'approved_by' => null,
        ])->assertRedirect(route('admin.staff.show', $staff))
            ->assertSessionHas('status', 'Staff account details updated.');

        $staff->refresh();
        $this->assertSame('Updated Staff', $staff->name);
        $this->assertSame('updated@example.test', $staff->email);
        $this->assertSame('+254712345678', $staff->phone);
        $this->assertSame('staff', $staff->role);
        $this->assertSame('active', $staff->status);
        $this->assertSame($admin->id, $staff->approved_by);
        $this->assertNotNull($staff->approved_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.account_updated', 'user_id' => $admin->id,
            'record_type' => User::class, 'record_id' => $staff->id,
        ]);
    }

    public function test_staff_edit_rejects_invalid_and_duplicate_emails_and_invalid_existing_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $other = User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
            'name' => 'Valid Name', 'email' => strtoupper($other->email), 'phone' => '0712345678',
        ])->assertSessionHasErrors('email');

        $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
            'name' => '', 'email' => 'not-an-email', 'phone' => '123',
        ])->assertSessionHasErrors(['name', 'email', 'phone']);

        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'staff.account_updated', 'record_id' => $staff->id]);
    }

    public function test_staff_edit_accepts_member_local_and_international_kenyan_phone_formats(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'phone' => '0712345678']);

        foreach (['0712345678', '0112345678', '+254712345678', '+254112345678', '254712345678', '254112345678'] as $phone) {
            $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
                'name' => $staff->name, 'email' => $staff->email, 'phone' => $phone,
            ])->assertRedirect(route('admin.staff.show', $staff))->assertSessionHasNoErrors();

            $this->assertSame($phone, $staff->fresh()->phone);
        }
    }

    public function test_staff_edit_rejects_unsupported_kenyan_phone_prefixes_and_lengths(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'phone' => '0712345678']);

        foreach (['0812345678', '071234567', '07123456789', '+254812345678', '+2541123456789'] as $phone) {
            $this->actingAs($admin)->put(route('admin.staff.update', $staff), [
                'name' => $staff->name, 'email' => $staff->email, 'phone' => $phone,
            ])->assertSessionHasErrors('phone');
            $this->assertSame('0712345678', $staff->fresh()->phone);
        }
    }

    public function test_only_administrators_can_open_or_submit_staff_edit(): void
    {
        $staffAdmin = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $target = User::factory()->create(['role' => 'staff']);

        $this->get(route('admin.staff.edit', $target))->assertRedirect(route('login'));
        $this->put(route('admin.staff.update', $target), [])->assertRedirect(route('login'));
        $this->actingAs($staffAdmin)->get(route('admin.staff.edit', $target))->assertForbidden();
        $this->actingAs($staffAdmin)->put(route('admin.staff.update', $target), [])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'pending']))
            ->get(route('admin.staff.edit', $target))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.staff.edit', User::factory()->create(['role' => 'admin'])))->assertNotFound();

        $this->assertSame('staff', $target->fresh()->role);
    }

    public function test_staff_directory_paginates_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(16)->create();

        $this->actingAs($admin)->get(route('admin.staff.index'))
            ->assertOk()->assertViewHas('staff', fn ($staff) => $staff->perPage() === 15 && $staff->total() === 17);
    }

    public function test_deactivation_preserves_user_audits_action_revokes_database_sessions_and_blocks_access(): void
    {
        Config::set('session.driver', 'database');
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['email' => 'deactivate@example.test', 'password' => 'Staff password 2026']);
        DB::table(config('session.table'))->insert([
            'id' => 'staff-management-session', 'user_id' => $staff->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => 'payload', 'last_activity' => time(),
        ]);

        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $staff))->assertRedirect(route('admin.staff.show', $staff));

        $this->assertDatabaseHas('users', ['id' => $staff->id, 'status' => 'inactive', 'role' => 'staff']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.account_deactivated', 'user_id' => $admin->id,
            'record_type' => User::class, 'record_id' => $staff->id,
        ]);
        $this->assertDatabaseMissing('sessions', ['id' => 'staff-management-session']);

        Auth::logout();
        $this->post('/login', ['login' => $staff->email, 'password' => 'Staff password 2026'])->assertSessionHasErrors('login');
        $this->actingAs($staff->fresh())->get(route('members.index'))->assertForbidden();
    }

    public function test_protected_routes_reload_account_status_instead_of_trusting_a_stale_session_user(): void
    {
        $staff = User::factory()->create();
        DB::table('users')->where('id', $staff->id)->update(['status' => 'inactive']);

        $this->actingAs($staff)->get(route('members.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_repeated_deactivation_is_safe_and_does_not_duplicate_audit_events(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $staff))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $staff))->assertRedirect();

        $this->assertSame(1, AuditLog::where('action', 'staff.account_deactivated')->where('record_id', $staff->id)->count());
        $this->assertSame('inactive', $staff->fresh()->status);
    }

    public function test_self_deactivation_and_last_administrator_deactivation_are_prevented(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $admin))->assertForbidden();

        $secondAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $secondAdmin))->assertRedirect();
        $this->assertSame('inactive', $secondAdmin->fresh()->status);
        $this->assertSame(1, User::where('role', 'admin')->where('status', 'active')->count());
    }

    public function test_reactivation_restores_approved_accounts_and_keeps_unapproved_accounts_pending(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $approved = User::factory()->create(['approved_by' => $admin->id, 'approved_at' => now()]);
        $pending = User::factory()->create(['status' => 'pending', 'approved_by' => null, 'approved_at' => null]);

        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $approved))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.staff.reactivate', $approved))->assertRedirect();
        $this->assertSame('active', $approved->fresh()->status);
        $this->assertSame($admin->id, $approved->fresh()->approved_by);
        $this->assertNotNull($approved->fresh()->approved_at);

        $this->actingAs($admin)->patch(route('admin.staff.deactivate', $pending))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.staff.reactivate', $pending))->assertRedirect();
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertNull($pending->fresh()->approved_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.account_reactivated', 'user_id' => $admin->id, 'record_id' => $pending->id]);
    }

    public function test_reactivation_cannot_reverse_an_unrelated_suspension_or_manual_inactive_state(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $suspended = User::factory()->create(['status' => 'suspended']);
        $manualInactive = User::factory()->create(['status' => 'inactive']);

        $this->actingAs($admin)->get(route('admin.staff.show', $suspended))->assertOk()->assertSee('blocked for another reason');
        $this->actingAs($admin)->patch(route('admin.staff.reactivate', $suspended))->assertStatus(409);
        $this->actingAs($admin)->patch(route('admin.staff.reactivate', $manualInactive))->assertStatus(409);
        $this->assertSame('suspended', $suspended->fresh()->status);
        $this->assertSame('inactive', $manualInactive->fresh()->status);
    }

    public function test_only_administrators_can_access_staff_management_actions(): void
    {
        $staffAdmin = User::factory()->create(['status' => 'pending']);
        $target = User::factory()->create();

        $this->get(route('admin.staff.index'))->assertRedirect(route('login'));
        $this->actingAs($staffAdmin)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($staffAdmin)->get(route('admin.staff.show', $target))->assertForbidden();
        $this->actingAs($staffAdmin)->patch(route('admin.staff.deactivate', $target))->assertForbidden();
        $this->actingAs(User::factory()->create())->patch(route('admin.staff.reactivate', $target))->assertForbidden();
        $this->assertSame('active', $target->fresh()->status);
    }
}
