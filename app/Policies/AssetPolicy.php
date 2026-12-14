<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AssetPolicy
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
        return $user->hasAnyPermission(['asset.view', 'asset.create', 'asset.edit', 'asset.export', 'hrm.view', 'hrm.manage']);
    }

    public function view(User $user, Asset $asset): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['asset.create', 'hrm.manage']);
    }

    public function update(User $user, Asset $asset): bool
    {
        return $user->hasAnyPermission(['asset.edit', 'hrm.manage']);
    }

    public function assign(User $user, Asset $asset): bool
    {
        return $user->hasAnyPermission(['asset.edit', 'hrm.manage']);
    }

    public function returnAsset(User $user, Asset $asset): bool
    {
        return $user->hasAnyPermission(['asset.edit', 'hrm.manage']);
    }

    public function delete(User $user, Asset $asset): bool
    {
        return $user->hasAnyPermission(['asset.delete', 'hrm.manage']);
    }
}
