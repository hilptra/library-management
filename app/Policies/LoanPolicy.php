<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    public function view(User $user, Loan $loan): bool
    {
        return $user->isAdmin() || $loan->user_id === $user->id;
    }

    public function cancel(User $user, Loan $loan): bool
    {
        return $user->role === 'member' && $loan->user_id === $user->id;
    }

    public function approve(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }

    public function returnBook(User $user, Loan $loan): bool
    {
        return $user->isAdmin();
    }
}
