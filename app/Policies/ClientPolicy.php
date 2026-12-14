<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClientPolicy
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
        return $user->hasPermission('crm.view') || $user->hasPermission('crm.manage');
    }

    public function view(User $user, Client $client): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['crm.client.create', 'crm.manage', 'document.create']);
    }

    public function update(User $user, Client $client): bool
    {
        return $user->hasAnyPermission(['crm.client.edit', 'crm.manage']);
    }

    public function downloadLegal(User $user, Client $client): bool
    {
        return $user->hasAnyPermission(['crm.view', 'crm.manage', 'crm.client.create', 'crm.client.edit']);
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->hasRole('R-OWN') || $user->hasAnyPermission(['crm.client.delete', 'crm.manage']);
    }
}
