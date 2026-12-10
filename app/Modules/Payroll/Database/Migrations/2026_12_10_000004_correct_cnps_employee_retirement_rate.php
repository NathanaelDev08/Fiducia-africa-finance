<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateCurrentContributionRate(4.8, 6.3);
        $this->updateStoredPayrollRules(4.8, 6.3);
    }

    public function down(): void
    {
        $this->updateCurrentContributionRate(6.3, 4.8);
        $this->updateStoredPayrollRules(6.3, 4.8);
    }

    private function updateCurrentContributionRate(float $from, float $to): void
    {
        if (! Schema::hasTable('social_contributions') || ! Schema::hasTable('social_contribution_rates')) {
            return;
        }

        $contributionId = DB::table('social_contributions')
            ->where('code', 'CNPS_RET')
            ->value('id');

        if ($contributionId === null) {
            return;
        }

        $today = now()->toDateString();

        DB::table('social_contribution_rates')
            ->where('social_contribution_id', $contributionId)
            ->where('employee_rate', $from)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $today))
            ->update(['employee_rate' => $to, 'updated_at' => now()]);
    }

    private function updateStoredPayrollRules(float $from, float $to): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        foreach (DB::table('settings')->where('key', 'payroll_rules')->get(['id', 'value']) as $setting) {
            if ($setting->value === null || $setting->value === '') {
                continue;
            }

            $rules = json_decode($setting->value, true);
            if (
                ! is_array($rules)
                || ! isset($rules['cnps']['employee_retirement_rate'])
                || (float) $rules['cnps']['employee_retirement_rate'] !== $from
            ) {
                continue;
            }

            $rules['cnps']['employee_retirement_rate'] = $to;
            DB::table('settings')->where('id', $setting->id)->update([
                'value' => json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
