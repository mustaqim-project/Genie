<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmployeePolicy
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
        return $user->hasPermission('hrm.view') || $user->hasPermission('hrm.manage');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->viewAny($user) || ((string) $employee->user_id === (string) $user->id);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['hrm.employee.create', 'hrm.manage']);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasAnyPermission(['hrm.employee.edit', 'hrm.manage']);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasAnyPermission(['hrm.employee.delete', 'hrm.manage']);
    }
}
