<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    /**
     * Admin, Pengawas, dan Officer dapat melihat daftar angsuran.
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
     * Admin, Pengawas, dan Officer dapat melihat detail angsuran.
     */
    public function view(User $user, Payment $payment): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Supervisor,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin dan Officer dapat membuat angsuran.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin dapat mengedit semua angsuran.
     * Officer hanya dapat mengedit angsuran dari pinjaman miliknya.
     */
    public function update(User $user, Payment $payment): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }

    /**
     * Admin dapat menghapus semua angsuran.
     * Officer hanya dapat menghapus angsuran dari pinjaman miliknya.
     */
    public function delete(User $user, Payment $payment): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::Officer,
        ], true);
    }
}
