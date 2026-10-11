<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isApproved() && in_array($user->role, ['admin', 'staff'], true);
    }
}
