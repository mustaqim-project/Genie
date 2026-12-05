<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Auth\Access\HandlesAuthorization;

class VendorBillPolicy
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
            || $user->hasPermission('finance.bill')
            || $user->hasPermission('accounting.view')
            || $user->hasPermission('finance.manage');
    }

    public function view(User $user, VendorBill $bill): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('finance.bill') || $user->hasPermission('finance.manage');
    }

    public function update(User $user, VendorBill $bill): bool
    {
        return $user->hasPermission('finance.bill') || $user->hasPermission('finance.manage');
    }

    public function approve(User $user, VendorBill $bill): bool
    {
        return $user->hasPermission('finance.ap_approve');
    }

    public function pay(User $user, VendorBill $bill): bool
    {
        return $user->hasPermission('finance.pay') || $user->hasPermission('finance.manage');
    }

    public function delete(User $user, VendorBill $bill): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
