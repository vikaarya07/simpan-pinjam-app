<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Saving;
use App\Models\User;

class SavingPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    public function view(User $user, Saving $saving): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }

    public function update(User $user, Saving $saving): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }

    public function delete(User $user, Saving $saving): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }
}
