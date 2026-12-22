<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('company_user')
            ->select(['company_id', 'user_id', 'permissions'])
            ->orderBy('company_id')
            ->orderBy('user_id')
            ->chunk(500, function ($memberships): void {
                foreach ($memberships as $membership) {
                    $permissions = is_string($membership->permissions)
                        ? json_decode($membership->permissions, true)
                        : [];
                    $permissions = is_array($permissions) ? $permissions : [];

                    if (array_key_exists('modules', $permissions)) {
                        continue;
                    }

                    $modules = DB::table('user_module_permissions')
                        ->join('system_modules', 'system_modules.id', '=', 'user_module_permissions.system_module_id')
                        ->where('user_module_permissions.user_id', $membership->user_id)
                        ->get([
                            'system_modules.code',
                            'user_module_permissions.can_view',
                            'user_module_permissions.can_create',
                            'user_module_permissions.can_edit',
                            'user_module_permissions.can_delete',
                        ])
                        ->mapWithKeys(static fn ($module): array => [$module->code => [
                            'can_view' => (bool) $module->can_view,
                            'can_create' => (bool) $module->can_create,
                            'can_edit' => (bool) $module->can_edit,
                            'can_delete' => (bool) $module->can_delete,
                        ]])
                        ->all();

                    $permissions['modules'] = $modules;
                    DB::table('company_user')
                        ->where('company_id', $membership->company_id)
                        ->where('user_id', $membership->user_id)
                        ->update(['permissions' => json_encode($permissions)]);
                }
            });
    }

    public function down(): void
    {
        // Keep scoped permissions: they may have been edited after this migration.
    }
};
