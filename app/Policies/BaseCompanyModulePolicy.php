<?php

namespace App\Policies;

use App\Models\User;
use App\Services\TenantCompanyAccessService;
use Illuminate\Database\Eloquent\Model;

abstract class BaseCompanyModulePolicy
{
    abstract protected function moduleCode(): string;

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasModule($this->moduleCode())
            || $user->hasAnyRole(['super-admin', 'admin-company', 'auditor']);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->checkRecordAccess($user, $record, 'can_view');
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasModulePermission($this->moduleCode(), 'can_create')
            || $user->hasAnyRole(['super-admin', 'admin-company']);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->checkRecordAccess($user, $record, 'can_edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->checkRecordAccess($user, $record, 'can_delete');
    }

    protected function checkRecordAccess(User $user, Model $record, string $permission): bool
    {
        $companyId = $record->getAttribute('company_id');
        if (! $companyId) {
            return $user->isSuperAdmin();
        }

        $access = app(TenantCompanyAccessService::class)->resolveAccess($user, (int) $companyId);
        if (! $access) {
            return false;
        }

        if ($access->source === 'system_admin') {
            return true;
        }

        if (array_key_exists('modules', $access->permissions)) {
            return $access->allowsModule($this->moduleCode(), $permission);
        }

        return $user->hasModulePermission($this->moduleCode(), $permission)
            || ($permission === 'can_view' && $user->hasAnyRole(['admin-company', 'auditor']))
            || $user->hasRole('admin-company');
    }
}
