<?php

namespace App\Support;

use App\Models\Company;

final readonly class TenantAccessContext
{
    public function __construct(
        public Company $company,
        public string $source,
        public ?string $role,
        public array $permissions = [],
    ) {}

    public function allows(string $permission): bool
    {
        if ($this->source === 'system_admin') {
            return true;
        }

        return (bool) data_get($this->permissions, $permission, false);
    }

    public function allowsModule(string $module, string $permission): bool
    {
        if ($this->source === 'system_admin') {
            return true;
        }

        return (bool) data_get($this->permissions, "modules.{$module}.{$permission}", false);
    }
}
