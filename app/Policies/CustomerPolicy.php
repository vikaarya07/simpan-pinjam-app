<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Member;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    public function view(User $user, Member $member): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }
}
