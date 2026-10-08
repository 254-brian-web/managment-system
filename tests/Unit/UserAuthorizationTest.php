<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\Member;
use App\Policies\MemberPolicy;
use PHPUnit\Framework\TestCase;

class UserAuthorizationTest extends TestCase
{
    public function test_only_active_administrators_are_administrators(): void
    {
        $admin = new User();
        $admin->forceFill(['role' => 'admin', 'status' => 'active']);
        $pending = new User();
        $pending->forceFill(['role' => 'admin', 'status' => 'pending']);

        $this->assertTrue($admin->isAdministrator());
        $this->assertFalse($pending->isAdministrator());
        $this->assertTrue($admin->isApproved());
        $this->assertFalse($pending->isApproved());
    }

    public function test_member_policy_limits_deletion_to_administrators(): void
    {
        $policy = new MemberPolicy();
        $staff = new User();
        $staff->forceFill(['role' => 'staff', 'status' => 'active']);
        $admin = new User();
        $admin->forceFill(['role' => 'admin', 'status' => 'active']);
        $pending = new User();
        $pending->forceFill(['role' => 'staff', 'status' => 'pending']);
        $member = new Member();

        $this->assertTrue($policy->viewAny($staff));
        $this->assertFalse($policy->delete($staff, $member));
        $this->assertTrue($policy->delete($admin, $member));
        $this->assertFalse($policy->viewAny($pending));
    }
}
