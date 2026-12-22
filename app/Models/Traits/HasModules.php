<?php
namespace App\Models\Traits;

use App\Models\SystemModule;
use App\Support\TenantAccessContext;
use Illuminate\Support\Facades\DB;

trait HasModules
{
    public function modules()
    {
        return $this->belongsToMany(SystemModule::class, 'user_module_permissions')
            ->withPivot(['can_view','can_create','can_edit','can_delete'])->withTimestamps();
    }

    public function isSystemAdmin(): bool
    {
        $superEmails = ['nathanaelkouassi55@gmail.com', 'admin@fiducia-africa.local'];

        if (in_array($this->email, $superEmails, true)) {
            return true;
        }

        return method_exists($this, 'hasRole') && $this->hasRole('super-admin');
    }

    public function isSuperAdmin(): bool
    {
        return $this->isSystemAdmin();
    }

    public function hasModule(string $code): bool
    {
        if ($this->isSuperAdmin()) return true;

        $scopedPermission = $this->tenantModulePermission($code, 'can_view');
        if ($scopedPermission !== null) {
            return $scopedPermission;
        }

        return $this->modules()->where('code', $code)->wherePivot('can_view', true)->exists();
    }

    public function hasModulePermission(string $code, string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! in_array($permission, ['can_view', 'can_create', 'can_edit', 'can_delete'], true)) {
            return false;
        }

        $scopedPermission = $this->tenantModulePermission($code, $permission);
        if ($scopedPermission !== null) {
            return $scopedPermission;
        }

        return $this->modules()->where('code', $code)->wherePivot($permission, true)->exists();
    }

    public function assignModules(array $moduleIds): void
    {
        $this->modules()->sync($moduleIds);
    }

    private function tenantModulePermission(string $module, string $permission): ?bool
    {
        $request = request();
        if (! $request->user()?->is($this)) {
            return null;
        }

        $context = $request->attributes->get('tenant_access');
        if (! $context instanceof TenantAccessContext) {
            return null;
        }

        if ($context->source === 'system_admin' || $context->source === 'cabinet_mandate') {
            return $context->allowsModule($module, $permission);
        }

        if ($context->source === 'company_membership'
            && array_key_exists('modules', $context->permissions)) {
            return $context->allowsModule($module, $permission);
        }

        return null;
    }
}
