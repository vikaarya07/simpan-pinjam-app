<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function view(User $user, Meeting $meeting): bool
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

    public function update(User $user, Meeting $meeting): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
        ], true);
    }
}
