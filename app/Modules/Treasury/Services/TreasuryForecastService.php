<?php

namespace App\Modules\Treasury\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class TreasuryForecastService
{
    /**
     * Projection de trésorerie dynamique à 30, 60 et 90 jours.
     */
    public function forecast(Company $company): array
    {
        $today = now()->toDateString();

        // Solde actuel (comptes classe 5 validés)
        $currentCash = (float) DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.status', 'posted')
            ->where('accounts.class_number', 5)
            ->sum(DB::raw('journal_items.debit - journal_items.credit'));

        // Estimation masse salariale mensuelle (dernier mois connu)
        $monthlyPayroll = (float) DB::table('payslips')
            ->where('company_id', $company->id)
            ->where('period_start', '>=', now()->subDays(45)->toDateString())
            ->sum('net_salary');

        $horizons = [];
        foreach ([30, 60, 90] as $days) {
            $limitDate = now()->addDays($days)->toDateString();
            $months = $days / 30;

            $receivables = (float) DB::table('sales_invoices')
                ->where('company_id', $company->id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->where(function ($q) use ($limitDate): void {
                    $q->whereNull('due_date')->orWhere('due_date', '<=', $limitDate);
                })
                ->sum(DB::raw('total_ttc - amount_paid'));

            $payables = (float) DB::table('purchase_invoices')
                ->where('company_id', $company->id)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->where(function ($q) use ($limitDate): void {
                    $q->whereNull('due_date')->orWhere('due_date', '<=', $limitDate);
                })
                ->sum(DB::raw('total_ttc - amount_paid'));

            $taxDue = (float) DB::table('tax_declarations')
                ->where('company_id', $company->id)
                ->whereIn('status', ['pending', 'draft'])
                ->sum('tax_amount');

            $payrollProjected = round($monthlyPayroll * $months, 2);
            $netDelta = round($receivables - $payables - $payrollProjected - $taxDue, 2);

            $horizons[] = [
                'horizon_days' => $days,
                'target_date' => $limitDate,
                'opening_balance' => round($currentCash, 2),
                'expected_inflows' => round($receivables, 2),
                'expected_payables' => round($payables, 2),
                'expected_payroll' => $payrollProjected,
                'expected_taxes' => round($taxDue, 2),
                'projected_balance' => round($currentCash + $netDelta, 2),
            ];
        }

        return [
            'as_of' => $today,
            'current_cash' => round($currentCash, 2),
            'monthly_payroll_estimate' => round($monthlyPayroll, 2),
            'horizons' => $horizons,
        ];
    }
}
