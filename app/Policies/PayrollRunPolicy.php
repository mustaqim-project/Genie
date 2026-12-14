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
        return $user->hasAnyPermission([
            'hrm.view', 'hrm.manage', 'finance.view',
            'hrm.payroll.create', 'hrm.payroll.approve', 'hrm.payroll.disburse', 'hrm.payroll.export',
        ]);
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
        return $user->hasAnyPermission(['hrm.payroll.create', 'hrm.manage', 'finance.manage']);
    }

    public function approve(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasAnyPermission(['hrm.payroll.approve', 'hrm.manage', 'finance.manage']);
    }

    public function disburse(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasAnyPermission(['hrm.payroll.disburse', 'hrm.manage', 'finance.manage']);
    }

    public function delete(User $user, PayrollRun $payrollRun): bool
    {
        return $user->isSuperAdmin() || $user->hasRole('R-OWN');
    }
}
