<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_administrator_can_view_own_account_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);

        $this->actingAs($admin)
            ->get(route('admin.account.settings'))
            ->assertOk()
            ->assertSee('Account Settings')
            ->assertSee('admin@example.test')
            ->assertSee('name="_token"', false)
            ->assertSee('name="_method" value="PUT"', false);
    }

    public function test_administrator_can_change_email_without_changing_account_identity_or_other_users(): void
    {
        $approver = User::factory()->create(['role' => 'admin']);
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'approved_by' => $approver->id,
            'approved_at' => now()->subDay(),
            'email_verified_at' => now()->subMonth(),
            'email' => 'admin@example.test',
        ]);
        $other = User::factory()->create(['email' => 'other@example.test']);
        $identity = [$admin->id, $admin->role, $admin->status, $admin->approved_by, $admin->approved_at];

        $this->actingAs($admin)
            ->put(route('admin.account.settings.email'), ['email' => ' NEW-ADMIN@example.test '])
            ->assertRedirect(route('admin.account.settings'))
            ->assertSessionHas('status', 'Email address updated.');

        $admin->refresh();
        $this->assertSame('new-admin@example.test', $admin->email);
        $this->assertNull($admin->email_verified_at);
        $this->assertSame($identity[0], $admin->id);
        $this->assertSame($identity[1], $admin->role);
        $this->assertSame($identity[2], $admin->status);
        $this->assertSame($identity[3], $admin->approved_by);
        $this->assertTrue($identity[4]->equalTo($admin->approved_at));
        $this->assertSame('other@example.test', $other->fresh()->email);
    }

    public function test_administrator_can_keep_their_own_email_and_duplicate_or_invalid_emails_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        User::factory()->create(['email' => 'used@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.account.settings.email'), ['email' => $admin->email])
            ->assertRedirect(route('admin.account.settings'))
            ->assertSessionHas('status', 'Email address updated.');

        $this->from(route('admin.account.settings'))
            ->put(route('admin.account.settings.email'), ['email' => 'not-an-email'])
            ->assertRedirect(route('admin.account.settings'))
            ->assertSessionHasErrors('email');

        $this->from(route('admin.account.settings'))
            ->put(route('admin.account.settings.email'), ['email' => 'used@example.test'])
            ->assertRedirect(route('admin.account.settings'))
            ->assertSessionHasErrors('email');

        $this->assertSame('admin@example.test', $admin->fresh()->email);
    }

    public function test_administrator_can_change_own_password_using_current_password_and_laravel_hashing(): void
    {
        $approver = User::factory()->create(['role' => 'admin']);
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'approved_by' => $approver->id,
            'approved_at' => now()->subDay(),
            'password' => 'Old administrator password',
        ]);
        $other = User::factory()->create(['password' => 'Other user password']);

        $this->actingAs($admin)
            ->put(route('admin.account.settings.password'), [
                'current_password' => 'Old administrator password',
                'password' => 'New administrator password 2026',
                'password_confirmation' => 'New administrator password 2026',
            ])
            ->assertRedirect(route('admin.account.settings'))
            ->assertSessionHas('status', 'Password updated.');

        $admin->refresh();
        $this->assertTrue(Hash::check('New administrator password 2026', $admin->password));
        $this->assertFalse(Hash::check('Old administrator password', $admin->password));
        $this->assertNotSame('New administrator password 2026', $admin->password);
        $this->assertSame('admin', $admin->role);
        $this->assertSame('active', $admin->status);
        $this->assertSame($approver->id, $admin->approved_by);
        $this->assertTrue(Hash::check('Other user password', $other->fresh()->password));
    }

    public function test_wrong_current_password_and_invalid_new_password_do_not_change_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'Old administrator password']);

        $this->from(route('admin.account.settings'))
            ->actingAs($admin)
            ->put(route('admin.account.settings.password'), [
                'current_password' => 'incorrect current password',
                'password' => 'New administrator password 2026',
                'password_confirmation' => 'New administrator password 2026',
            ])->assertRedirect(route('admin.account.settings'))
            ->assertSessionHasErrors('current_password');

        $this->from(route('admin.account.settings'))
            ->put(route('admin.account.settings.password'), [
                'current_password' => 'Old administrator password',
                'password' => 'short',
                'password_confirmation' => 'does not match',
            ])->assertRedirect(route('admin.account.settings'))
            ->assertSessionHasErrors(['password']);

        $this->assertTrue(Hash::check('Old administrator password', $admin->fresh()->password));
    }

    public function test_guests_and_non_administrators_cannot_access_account_settings(): void
    {
        $this->get(route('admin.account.settings'))->assertRedirect(route('login'));

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)
            ->get(route('admin.account.settings'))
            ->assertForbidden();

        $this->put(route('admin.account.settings.email'), ['email' => 'changed@example.test'])->assertForbidden();
        $this->put(route('admin.account.settings.password'), [
            'current_password' => 'password',
            'password' => 'New password 2026',
            'password_confirmation' => 'New password 2026',
        ])->assertForbidden();
    }

    public function test_submitted_user_id_cannot_direct_updates_to_another_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'Old administrator password']);
        $other = User::factory()->create(['email' => 'other@example.test', 'password' => 'Other user password']);

        $this->actingAs($admin)
            ->put(route('admin.account.settings.email'), [
                'user_id' => $other->id,
                'email' => 'admin-new@example.test',
                'role' => 'staff',
                'status' => 'inactive',
            ])->assertRedirect(route('admin.account.settings'));

        $this->put(route('admin.account.settings.password'), [
            'user_id' => $other->id,
            'current_password' => 'Old administrator password',
            'password' => 'New administrator password 2026',
            'password_confirmation' => 'New administrator password 2026',
        ])->assertRedirect(route('admin.account.settings'));

        $this->assertSame('admin-new@example.test', $admin->fresh()->email);
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertSame('active', $admin->fresh()->status);
        $this->assertTrue(Hash::check('New administrator password 2026', $admin->fresh()->password));
        $this->assertSame('other@example.test', $other->fresh()->email);
        $this->assertTrue(Hash::check('Other user password', $other->fresh()->password));
    }
}
