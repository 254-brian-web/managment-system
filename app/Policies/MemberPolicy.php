<?php

namespace App\Policies;

use App\Models\Member;
use App\Models\User;

class MemberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isApproved() && in_array($user->role, ['admin', 'staff'], true);
    }

    public function viewIntelligence(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function viewReports(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function revokeQrCode(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function generateQrCode(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function changeStatus(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Member $member): bool
    {
        return $user->isAdministrator();
    }

    public function import(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function uploadDocument(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function viewDocument(User $user, Member $member): bool
    {
        return $this->viewAny($user);
    }

    public function deleteDocument(User $user, Member $member): bool
    {
        return $user->isAdministrator();
    }
}
