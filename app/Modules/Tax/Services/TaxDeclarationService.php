<?php

namespace App\Modules\Tax\Services;

use App\Models\Company;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Tax\Models\Tax;
use App\Modules\Tax\Models\TaxDeclaration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TaxDeclarationService
{
    public function generateRegimeDraft(Company $company, int $year): TaxDeclaration
    {
        if (! in_array($company->tax_regime, Company::TAX_REGIMES, true)) {
            throw new InvalidArgumentException('Le profil de l’entreprise ne contient pas de régime fiscal valide.');
        }

        $existing = TaxDeclaration::query()
            ->where('company_id', $company->id)
            ->where('type', 'regime_tax')
            ->where('period', (string) $year)
            ->first();
        if ($existing && $existing->status !== 'pending') {
            throw ValidationException::withMessages([
                'year' => 'Cette fiche a déjà été déposée ou payée et ne peut pas être régénérée.',
            ]);
        }

        return $this->saveRegimeDraft($company, $year, [
            'turnover' => (float) ($company->annual_turnover ?? 0),
            'activity' => $company->tax_activity ?? 'other',
            'has_cga' => (bool) $company->has_approved_management_center,
            'taxable_profit' => null,
            'notes' => null,
        ]);
    }

    public function updateRegimeDraft(TaxDeclaration $declaration, array $input): TaxDeclaration
    {
        $profile = $declaration->declaration_data['profile'] ?? [];

        return $this->saveRegimeDraft($declaration->company, (int) $declaration->period, [
            'turnover' => (float) $input['turnover'],
            'activity' => $input['activity'] ?? $profile['activity'] ?? 'other',
            'has_cga' => (bool) ($input['has_cga'] ?? $profile['has_cga'] ?? false),
            'taxable_profit' => isset($input['taxable_profit']) && $input['taxable_profit'] !== ''
                ? (float) $input['taxable_profit']
                : null,
            'notes' => $input['notes'] ?? $declaration->notes,
        ]);
    }

    private function saveRegimeDraft(Company $company, int $year, array $profile): TaxDeclaration
    {
        $estimate = app(TaxRegimeService::class)->simulate([
            'regime' => $company->tax_regime,
            'turnover' => $profile['turnover'],
            'activity' => $profile['activity'],
            'has_cga' => $profile['has_cga'],
            'taxable_profit' => $profile['taxable_profit'],
        ]);

        return TaxDeclaration::updateOrCreate(
            ['company_id' => $company->id, 'type' => 'regime_tax', 'period' => (string) $year],
            [
                'reference' => strtoupper($company->tax_regime) . '-' . $year,
                'regime_code' => $company->tax_regime,
                'due_date' => null,
                'status' => 'pending',
                'base_amount' => $profile['turnover'],
                'tax_amount' => $estimate['estimated_tax'] ?? 0,
                'notes' => $profile['notes'],
                'declaration_data' => [
                    'profile' => $profile,
                    'estimate' => $estimate,
                ],
                'is_provisional' => true,
                'provisional_confirmed_at' => null,
            ]
        );
    }

    /**
     * Génère les déclarations mensuelles (TVA + Taxe sur salaires) pour une période YYYY-MM
     */
    public function generateForPeriod(Company $company, string $period): array
    {
        $start = $period . '-01';
        $end = date('Y-m-t', strtotime($start));
        $dueDate = date('Y-m-15', strtotime($start . ' +1 month'));
        $created = [];

        // ---- 1. TVA (collectée 443 - déductible 445) ----
        $collected = $this->accountSum($company, '443', $start, $end, 'credit');
        $deductible = $this->accountSum($company, '445', $start, $end, 'debit');
        $vatDue = max(0, $collected - $deductible);

        if ($collected > 0 || $vatDue > 0) {
            $vatRate = $this->rate($company, 'TVA_18', $start) ?? 18;
            $base = $vatRate > 0 ? round($collected * 100 / $vatRate, 2) : 0;

            $created[] = TaxDeclaration::updateOrCreate(
                ['company_id' => $company->id, 'type' => 'vat', 'period' => $period],
                [
                    'reference' => 'TVA-' . str_replace('-', '', $period),
                    'due_date' => $dueDate,
                    'status' => 'pending',
                    'base_amount' => $base,
                    'tax_amount' => round($vatDue, 2),
                ]
            );
        }

        // ---- 2. Taxe sur salaires (base = masse salariale brute) ----
        $gross = (float) Payslip::where('company_id', $company->id)
            ->whereBetween('period_start', [$start, $end])
            ->sum('gross_salary');

        if ($gross > 0) {
            $tsRate = $this->rate($company, 'TS', $start) ?? 4.5;

            $created[] = TaxDeclaration::updateOrCreate(
                ['company_id' => $company->id, 'type' => 'tax_on_salaries', 'period' => $period],
                [
                    'reference' => 'TS-' . str_replace('-', '', $period),
                    'due_date' => $dueDate,
                    'status' => 'pending',
                    'base_amount' => $gross,
                    'tax_amount' => round($gross * $tsRate / 100, 2),
                ]
            );
        }

        return $created;
    }

    /**
     * Génère la déclaration IS annuelle (si bénéfice)
     */
    public function generateCorporateIncomeTax(Company $company, int $year): ?TaxDeclaration
    {
        $pnl = app(\App\Modules\Reporting\Services\AccountingReportService::class)->getProfitAndLoss($company);
        $net = (float) $pnl['net_income'];

        if ($net <= 0) return null;

        $isRate = $this->rate($company, 'IS', $year . '-12-31') ?? 27;

        return TaxDeclaration::updateOrCreate(
            ['company_id' => $company->id, 'type' => 'corporate_income_tax', 'period' => (string) $year],
            [
                'reference' => 'IS-' . $year,
                'due_date' => ($year + 1) . '-04-30',
                'status' => 'pending',
                'base_amount' => $net,
                'tax_amount' => round($net * $isRate / 100, 2),
            ]
        );
    }

    /**
     * Solde d'un compte (préfixe) sur une période
     */
    protected function accountSum(Company $company, string $prefix, string $start, string $end, string $side): float
    {
        $query = DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.entry_date', [$start, $end])
            ->where('accounts.number', 'like', $prefix . '%');

        return (float) ($side === 'credit'
            ? $query->sum(DB::raw('journal_items.credit - journal_items.debit'))
            : $query->sum(DB::raw('journal_items.debit - journal_items.credit')));
    }

    /**
     * Taux actif à une date (moteur de règles à dates d'effet)
     */
    protected function rate(Company $company, string $code, string $date): ?float
    {
        $tax = Tax::where('company_id', $company->id)->where('code', $code)->first();
        if (!$tax) return null;

        $rate = $tax->rates()
            ->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $date))
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->first();

        return $rate ? (float) $rate->rate : null;
    }
}
