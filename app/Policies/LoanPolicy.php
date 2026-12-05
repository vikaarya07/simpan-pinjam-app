<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    /**
     * Admin, Pengawas, dan Officer dapat melihat daftar pinjaman.
     */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin, Pengawas, dan Officer dapat melihat detail pinjaman.
     */
    public function view(User $user, Loan $loan): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin dan Officer dapat membuat pinjaman.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin dapat mengedit semua pinjaman.
     * Officer hanya dapat mengedit pinjaman miliknya sendiri.
     */
    public function update(User $user, Loan $loan): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $user->role === UserRole::Officer
            && $loan->user_id !== null
            && (int) $user->id === (int) $loan->user_id;
    }

    /**
     * Admin dapat menghapus semua pinjaman.
     * Officer hanya dapat menghapus pinjaman miliknya sendiri.
     */
    public function delete(User $user, Loan $loan): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $user->role === UserRole::Officer
            && $loan->user_id !== null
            && (int) $user->id === (int) $loan->user_id;
    }
}
