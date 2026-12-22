<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Company extends Model
{
    use SoftDeletes;

    public const MANAGEMENT_MODES = [
        'CABINET_MANAGED',
        'SELF_MANAGED',
        'HYBRID',
    ];

    public const TAX_REGIMES = [
        'tce',
        'tee',
        'micro_entreprise',
        'reel_simplifie',
        'reel_normal',
    ];

    protected $fillable = [
        'name',
        'slug',
        'short_name',
        'logo_path',
        'address',
        'phone',
        'email',
        'rccm',
        'ncc',
        'tax_id',
        'tax_regime',
        'annual_turnover',
        'tax_activity',
        'has_approved_management_center',
        'tax_service_center',
        'social_id',
        'currency',
        'timezone',
        'is_active',
        'suspended_at',
        'archived_at',
        'is_blocked',
        'blocked_at',
        'cabinet_id',
        'management_mode',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'suspended_at' => 'datetime',
        'archived_at' => 'datetime',
        'is_blocked' => 'boolean',
        'blocked_at' => 'datetime',
        'annual_turnover' => 'decimal:2',
        'has_approved_management_center' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (empty($company->slug)) {
                $slug = Str::slug($company->name);
                $base = $slug;
                $index = 1;

                while (static::where('slug', $slug)->exists()) {
                    $slug = $base . '-' . $index++;
                }

                $company->slug = $slug;
            }
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role', 'is_active', 'permissions')
            ->withTimestamps();
    }

    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(Cabinet::class);
    }

    public function cabinetAccess(): HasMany
    {
        return $this->hasMany(CabinetCompanyAccess::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(\App\Modules\Hr\Models\Employee::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(\App\Modules\Payroll\Models\Payslip::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(\App\Modules\Sales\Models\Client::class);
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(\App\Modules\Sales\Models\SalesInvoice::class);
    }

    public function taxRegimeHistory(): HasMany
    {
        return $this->hasMany(\App\Modules\Tax\Models\CompanyTaxRegimeHistory::class)->latest('effective_at');
    }

    public function currentSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->whereIn('status', ['active', 'trial'])
            ->latest('starts_at')
            ->first();
    }
}
