<?php

namespace App\Modules\Tax\Models;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyTaxRegimeHistory extends Model
{
    protected $table = 'company_tax_regime_history';

    protected $fillable = [
        'company_id',
        'changed_by',
        'old_profile',
        'new_profile',
        'source',
        'effective_at',
    ];

    protected $casts = [
        'old_profile' => 'array',
        'new_profile' => 'array',
        'effective_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
