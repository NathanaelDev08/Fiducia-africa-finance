<?php

namespace App\Modules\Tax\Services;

use App\Models\Company;
use App\Modules\Tax\Models\CompanyTaxRegimeHistory;
use Illuminate\Support\Facades\DB;

class CompanyTaxProfileService
{
    private const PROFILE_FIELDS = [
        'tax_regime',
        'annual_turnover',
        'tax_activity',
        'has_approved_management_center',
        'tax_service_center',
    ];

    public function recordInitial(Company $company, ?int $actorId = null): void
    {
        CompanyTaxRegimeHistory::create([
            'company_id' => $company->id,
            'changed_by' => $actorId,
            'old_profile' => null,
            'new_profile' => $this->profile($company),
            'source' => 'creation',
            'effective_at' => now(),
        ]);
    }

    public function update(Company $company, array $attributes, ?int $actorId = null): void
    {
        $attributes = array_intersect_key($attributes, array_flip(self::PROFILE_FIELDS));
        $before = $this->profile($company);
        $after = array_replace($before, $attributes);

        if ($this->normalize($before) === $this->normalize($after)) {
            return;
        }

        DB::transaction(function () use ($company, $attributes, $actorId, $before, $after): void {
            $company->update($attributes);

            CompanyTaxRegimeHistory::create([
                'company_id' => $company->id,
                'changed_by' => $actorId,
                'old_profile' => $before,
                'new_profile' => $after,
                'source' => 'manual',
                'effective_at' => now(),
            ]);
        });
    }

    private function profile(Company $company): array
    {
        return [
            'tax_regime' => $company->tax_regime,
            'annual_turnover' => $company->annual_turnover,
            'tax_activity' => $company->tax_activity ?? 'other',
            'has_approved_management_center' => (bool) $company->has_approved_management_center,
            'tax_service_center' => $company->tax_service_center ?? 'cdi',
        ];
    }

    private function normalize(array $profile): array
    {
        if ($profile['annual_turnover'] !== null && $profile['annual_turnover'] !== '') {
            $profile['annual_turnover'] = number_format((float) $profile['annual_turnover'], 2, '.', '');
        }
        $profile['has_approved_management_center'] = (bool) $profile['has_approved_management_center'];

        return $profile;
    }
}
