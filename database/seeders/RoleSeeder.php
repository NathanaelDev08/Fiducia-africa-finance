<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'accounting.view', 'accounting.create', 'accounting.validate',
            'sales.view', 'sales.create', 'sales.validate',
            'purchasing.view', 'purchasing.create', 'purchasing.validate',
            'hr.view', 'hr.create', 'hr.manage',
            'payroll.view', 'payroll.calculate', 'payroll.validate', 'payroll.post',
            'tax.view', 'tax.manage',
            'treasury.view', 'treasury.manage',
            'reports.view', 'reports.export',
            'settings.manage', 'users.manage', 'audit.view',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $roles = [
            'super-admin',
            'admin-company',
            'accountant',
            'hr-manager',
            'payroll-manager',
            'payroll-approver',
            'tax-manager',
            'auditor',
            'manager',
            'employee',
            'commercial',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate([
                'name' => $role,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissions = [
            'super-admin' => $permissions,
            'admin-company' => $permissions,
            'accountant' => [
                'accounting.view', 'accounting.create', 'accounting.validate', 'payroll.post',
                'payroll.view',
                'sales.view', 'purchasing.view', 'treasury.view',
                'reports.view', 'reports.export', 'audit.view',
            ],
            'hr-manager' => ['hr.view', 'hr.create', 'hr.manage', 'reports.view'],
            'payroll-manager' => ['payroll.view', 'payroll.calculate', 'hr.view', 'reports.view'],
            'payroll-approver' => ['payroll.view', 'payroll.validate', 'reports.view'],
            'tax-manager' => ['tax.view', 'tax.manage', 'accounting.view', 'reports.view', 'reports.export'],
            'auditor' => ['accounting.view', 'sales.view', 'purchasing.view', 'hr.view', 'payroll.view', 'tax.view', 'treasury.view', 'reports.view', 'audit.view'],
            'manager' => ['accounting.view', 'sales.view', 'purchasing.view', 'hr.view', 'payroll.view', 'tax.view', 'treasury.view', 'reports.view', 'reports.export'],
            'employee' => ['hr.view'],
            'commercial' => ['sales.view', 'sales.create', 'reports.view'],
        ];

        foreach ($rolePermissions as $roleName => $rolePermissionNames) {
            Role::findByName($roleName, 'web')->syncPermissions($rolePermissionNames);
        }
    }
}
