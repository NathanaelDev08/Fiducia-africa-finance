<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const RUBRICS = [
        ['code' => 'HEURES_SUP_T1', 'name' => 'Heures supplémentaires — tranche 1', 'type' => 'earning', 'display_order' => 20, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'HEURES_SUP_T2', 'name' => 'Heures supplémentaires — tranche 2', 'type' => 'earning', 'display_order' => 21, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'HEURES_SUP_T3', 'name' => 'Heures supplémentaires — tranche 3', 'type' => 'earning', 'display_order' => 22, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'HEURES_SUP_T4', 'name' => 'Heures supplémentaires — tranche 4', 'type' => 'earning', 'display_order' => 23, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'ABSENCE_JOURS', 'name' => 'Retenue pour jours d’absence', 'type' => 'deduction', 'display_order' => 30, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'RETARD_HEURES', 'name' => 'Retenue pour heures de retard', 'type' => 'deduction', 'display_order' => 31, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'INDEMNITE_TRANSPORT', 'name' => 'Indemnité de transport', 'type' => 'earning', 'display_order' => 40, 'is_taxable' => false, 'is_subject_to_contributions' => false],
        ['code' => 'INDEMNITE_REPRESENTATION', 'name' => 'Indemnité de représentation', 'type' => 'earning', 'display_order' => 41, 'is_taxable' => false, 'is_subject_to_contributions' => false],
        ['code' => 'PRIME_EXCEPTIONNELLE', 'name' => 'Prime exceptionnelle', 'type' => 'earning', 'display_order' => 42, 'is_taxable' => true, 'is_subject_to_contributions' => true],
        ['code' => 'AVANCE_SALAIRE', 'name' => 'Remboursement d’avance sur salaire', 'type' => 'deduction', 'display_order' => 50, 'is_taxable' => false, 'is_subject_to_contributions' => false],
        ['code' => 'ASSURANCE_COMPLEMENTAIRE', 'name' => 'Assurance complémentaire', 'type' => 'deduction', 'display_order' => 51, 'is_taxable' => false, 'is_subject_to_contributions' => false],
    ];

    public function up(): void
    {
        foreach (self::RUBRICS as $rubric) {
            $exists = DB::table('pay_items')
                ->whereNull('company_id')
                ->where('code', $rubric['code'])
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('pay_items')->insert([
                'company_id' => null,
                'code' => $rubric['code'],
                'name' => $rubric['name'],
                'type' => $rubric['type'],
                'calculation_method' => 'formula',
                'base_type' => 'gross',
                'is_taxable' => $rubric['is_taxable'],
                'is_subject_to_contributions' => $rubric['is_subject_to_contributions'],
                'is_visible_on_payslip' => true,
                'display_order' => $rubric['display_order'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $codes = array_column(self::RUBRICS, 'code');
        DB::table('pay_items')
            ->whereNull('company_id')
            ->whereIn('code', $codes)
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('payslip_items')
                ->whereColumn('payslip_items.pay_item_id', 'pay_items.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('payroll_variables')
                ->whereColumn('payroll_variables.pay_item_id', 'pay_items.id'))
            ->delete();
    }
};
