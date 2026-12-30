<?php

namespace App\Models\Traits;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            if (! app()->bound('current_company')) {
                return;
            }

            $company = app('current_company');
            if ($company instanceof Company) {
                $builder->where($builder->getModel()->qualifyColumn('company_id'), $company->id);
            }
        });

        static::creating(function ($model): void {
            if ($model->getAttribute('company_id') !== null || ! app()->bound('current_company')) {
                return;
            }

            $company = app('current_company');
            if ($company instanceof Company) {
                $model->setAttribute('company_id', $company->id);
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeForCompany(Builder $query, int|Company $company): Builder
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        return $query->withoutGlobalScope('company')
            ->where($query->getModel()->qualifyColumn('company_id'), $companyId);
    }
}
