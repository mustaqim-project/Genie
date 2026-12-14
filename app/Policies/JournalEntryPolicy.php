<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class JournalEntryPolicy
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
        return $user->hasPermission('accounting.view') || $user->hasPermission('accounting.manage');
    }

    public function view(User $user, JournalEntry $entry): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['accounting.journal.manage', 'accounting.manage']);
    }

    public function update(User $user, JournalEntry $entry): bool
    {
        return $user->hasAnyPermission(['accounting.journal.manage', 'accounting.manage']);
    }

    public function reverse(User $user, JournalEntry $entry): bool
    {
        return $user->hasAnyPermission(['accounting.journal.manage', 'accounting.manage']);
    }

    public function delete(User $user, JournalEntry $entry): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
