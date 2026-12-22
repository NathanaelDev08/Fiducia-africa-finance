<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;

class TenantAuditService
{
    public function record(
        ?User $user,
        ?Company $company,
        string $action,
        ?string $resource,
        string $result,
        array $metadata = [],
    ): void {
        AuditLog::create([
            'user_id' => $user?->id,
            'company_id' => $company?->id,
            'action' => $action,
            'resource' => $resource,
            'result' => $result,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
