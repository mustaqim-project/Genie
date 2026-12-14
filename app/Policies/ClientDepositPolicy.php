<?php

namespace App\Policies;

use App\Models\ClientDeposit;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClientDepositPolicy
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
        return $user->hasAnyPermission(['finance.view', 'finance.manage', 'finance.deposit.manage']);
    }

    public function view(User $user, ClientDeposit $deposit): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['finance.deposit.manage', 'finance.manage', 'finance.pay', 'finance.invoice']);
    }

    public function confirm(User $user, ClientDeposit $deposit): bool
    {
        return $user->hasAnyPermission(['finance.deposit.manage', 'finance.manage', 'finance.pay']);
    }

    public function deduct(User $user, ClientDeposit $deposit): bool
    {
        return $user->hasAnyPermission(['finance.deposit.manage', 'finance.manage', 'finance.pay', 'finance.invoice']);
    }

    public function delete(User $user, ClientDeposit $deposit): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
