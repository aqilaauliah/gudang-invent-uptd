<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage-transactions');
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return $user->can('manage-transactions');
    }

    public function create(User $user): bool
    {
        return $user->can('manage-transactions');
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $user->hasRole('Admin') && $user->can('manage-transactions');
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $user->hasRole('Admin') && $user->can('manage-transactions');
    }
}
