<?php

namespace App\Modules\Treasury\Models;

use App\Models\Company;
use App\Models\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashRegister extends Model
{
    use BelongsToCompany;
    protected $fillable = [
        'company_id',
        'period_start',
        'period_end',
        'opening_balance',
        'closing_balance',
        'status',
        'expected_closing_balance',
        'reconciliation_difference',
        'closed_at',
        'closed_by',
        'expected_closing_balance',
        'reconciliation_difference',
        'closed_at',
        'closed_by',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'opening_balance' => 'decimal:2',
        'closing_balance' => 'decimal:2',
        'expected_closing_balance' => 'decimal:2',
        'reconciliation_difference' => 'decimal:2',
        'closed_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }
}
