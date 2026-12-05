<?php

namespace App\Policies;

use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PayrollRunPolicy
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
        return $user->hasPermission('hrm.view')
            || $user->hasPermission('hrm.manage')
            || $user->hasPermission('finance.view');
    }

    public function view(User $user, PayrollRun $payrollRun): bool
    {
        return $this->viewAny($user);
    }

    public function export(User $user, PayrollRun $payrollRun): bool
    {
        return $this->viewAny($user);
    }

    public function generate(User $user): bool
    {
        return $user->hasPermission('hrm.manage') || $user->hasPermission('finance.manage');
    }

    public function approve(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('hrm.manage') || $user->hasPermission('finance.manage');
    }

    public function disburse(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('hrm.manage') || $user->hasPermission('finance.manage');
    }

    public function delete(User $user, PayrollRun $payrollRun): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
