<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\Payslip;
use App\Services\TenantCompanyAccessService;

class PayrollPolicy
{
    /**
     * Determine whether the user can view any pay runs.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasModule('payroll')
            || $user->hasAnyRole([
                'super-admin',
                'admin-company',
                'payroll-manager',
                'payroll-approver',
                'accountant',
                'auditor',
            ]);
    }

    /**
     * Determine whether the user can view the pay run.
     */
    public function view(User $user, PayRun $payRun): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payRun->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_view');
        }

        return $user->hasModule('payroll')
            || $user->hasAnyRole([
                'super-admin',
                'admin-company',
                'payroll-manager',
                'payroll-approver',
                'accountant',
                'auditor',
            ]);
    }

    /**
     * Determine whether the user can create pay runs.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-company'])
            || $user->can('payroll.calculate');
    }

    /**
     * Determine whether the user can calculate the pay run.
     */
    public function calculate(User $user, PayRun $payRun): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payRun->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_edit');
        }

        return $user->hasAnyRole(['admin-company']) || $user->can('payroll.calculate');
    }

    /**
     * Determine whether the user can validate the pay run.
     */
    public function validate(User $user, PayRun $payRun): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payRun->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_edit');
        }

        return $user->hasAnyRole(['super-admin', 'admin-company']) || $user->can('payroll.validate');
    }

    /**
     * Determine whether the user can post a validated pay run to accounting.
     */
    public function post(User $user, PayRun $payRun): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payRun->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_edit');
        }

        return $user->hasModulePermission('payroll', 'can_edit')
            || $user->hasAnyRole(['super-admin', 'admin-company'])
            || $user->can('payroll.post');
    }

    /**
     * Determine whether the user can lock the pay run.
     */
    public function lock(User $user, PayRun $payRun): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payRun->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_edit');
        }

        return $user->hasAnyRole([
            'super-admin',
            'admin-company',
        ]);
    }

    /**
     * Determine whether the user can view payslips.
     */
    public function viewPayslip(User $user, Payslip $payslip): bool
    {
        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, $payslip->company_id);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        // Un employé ne peut voir que ses propres bulletins
        if ($user->hasRole('employee')) {
            $employee = $payslip->employee;
            return $employee && $employee->user_id === $user->id;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule('payroll', 'can_view');
        }

        return $user->hasAnyRole([
            'admin-company',
            'payroll-manager',
            'accountant',
            'auditor',
        ]);
    }

    /**
     * Determine whether the user can delete a payslip.
     */
    public function deletePayslip(User $user, Payslip $payslip): bool
    {
        return $user->companies()->where('companies.id', $payslip->company_id)->exists()
            && ($user->hasAnyRole(['super-admin', 'admin-company']) || $user->can('payroll.calculate'));
    }
}
