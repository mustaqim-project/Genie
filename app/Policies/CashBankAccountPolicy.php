<?php

namespace App\Policies;

use App\Models\CashBankAccount;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashBankAccountPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('finance.view')
            || $user->hasPermission('accounting.view')
            || $user->hasPermission('finance.manage');
    }

    public function view(User $user, CashBankAccount $account): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('finance.manage') || $user->hasPermission('accounting.manage');
    }

    public function update(User $user, CashBankAccount $account): bool
    {
        return $user->hasPermission('finance.manage') || $user->hasPermission('accounting.manage');
    }

    public function mutate(User $user, CashBankAccount $account): bool
    {
        return $user->hasPermission('finance.manage') || $user->hasPermission('accounting.manage');
    }

    public function reconcile(User $user, CashBankAccount $account): bool
    {
        return $user->hasPermission('finance.manage') || $user->hasPermission('accounting.manage');
    }

    public function delete(User $user, CashBankAccount $account): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
