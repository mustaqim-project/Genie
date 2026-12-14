<?php

namespace App\Policies;

use App\Models\ClientInvoice;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClientInvoicePolicy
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
        return $user->hasAnyPermission([
            'finance.view', 'accounting.view', 'finance.manage',
            'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit',
        ]);
    }

    public function view(User $user, ClientInvoice $invoice): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['finance.invoice.create', 'finance.invoice', 'finance.manage']);
    }

    public function update(User $user, ClientInvoice $invoice): bool
    {
        return $user->hasAnyPermission(['finance.invoice.edit', 'finance.invoice', 'finance.manage']);
    }

    public function delete(User $user, ClientInvoice $invoice): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }

    public function pay(User $user, ClientInvoice $invoice): bool
    {
        return $user->hasPermission('finance.pay') || $user->hasPermission('finance.manage');
    }
}
