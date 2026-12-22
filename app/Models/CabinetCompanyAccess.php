<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CabinetCompanyAccess extends Model
{
    protected $table = 'cabinet_company_access';

    protected $fillable = [
        'cabinet_id',
        'company_id',
        'access_level',
        'permissions',
        'mandate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'mandate' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(Cabinet::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
