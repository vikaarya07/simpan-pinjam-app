<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Member;
use App\Models\User;

class MemberPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function view(User $user, Member $member): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function update(User $user, Member $member): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function delete(User $user, Member $member): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }
}
