<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RefreshLoadTestDashboard extends Command
{
    protected $signature = 'load-test:refresh-dashboard
        {--company= : Load-test company ID}
        {--confirm= : Required confirmation token}';

    protected $description = 'Make marked load-test ledger data visible in dashboard metrics';

    public function handle(): int
    {
        $companyId = (int) $this->option('company');
        $company = Company::find($companyId);

        if (! $company || ! str_starts_with($company->name, '[CHARGE TEST]')) {
            $this->error('Refusing to update: company is missing or is not marked as a load test.');
            return self::FAILURE;
        }

        if ($this->option('confirm') !== "REFRESH_LOAD_TEST_{$companyId}") {
            $this->error("Update blocked: use --confirm=REFRESH_LOAD_TEST_{$companyId}");
            return self::FAILURE;
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('This operation requires PostgreSQL.');
            return self::FAILURE;
        }

        $entriesCount = DB::table('accounting_entries')
            ->where('company_id', $companyId)
            ->where('reference', 'like', '[CHARGE TEST]%')
            ->count();

        if ($entriesCount === 0) {
            $this->error('No marked load-test entries were found for this company.');
            return self::FAILURE;
        }

        $chartId = DB::table('chart_accounts')
            ->where('company_id', $companyId)
            ->value('id');

        if (! $chartId) {
            $this->error('The load-test chart of accounts is missing.');
            return self::FAILURE;
        }

        $accounts = [
            'expense' => $this->accountId($companyId, $chartId, '600000', '[CHARGE TEST] Charges', 6, 'expense'),
            'bank' => $this->accountId($companyId, $chartId, '521000', '[CHARGE TEST] Banque', 5, 'bank'),
            'receivable' => $this->accountId($companyId, $chartId, '411000', '[CHARGE TEST] Client', 4, 'customer'),
            'revenue' => $this->accountId($companyId, $chartId, '701000', '[CHARGE TEST] Produits', 7, 'revenue'),
        ];

        $threshold = 'LT-' . str_pad((string) intdiv($entriesCount, 2), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($companyId, $accounts, $threshold) {
            DB::statement(
                <<<'SQL'
UPDATE accounting_entries
SET status = 'validated', updated_at = NOW()
WHERE company_id = ?
  AND reference LIKE '[CHARGE TEST]%'
SQL,
                [$companyId]
            );

            DB::statement(
                <<<'SQL'
UPDATE accounting_entry_lines AS lines
SET account_id = CASE
    WHEN entries.entry_number <= ? AND lines.sort_order = 1 THEN CAST(? AS BIGINT)
    WHEN entries.entry_number <= ? AND lines.sort_order = 2 THEN CAST(? AS BIGINT)
    WHEN entries.entry_number > ? AND lines.sort_order = 1 THEN CAST(? AS BIGINT)
    ELSE CAST(? AS BIGINT)
END
FROM accounting_entries AS entries
WHERE lines.entry_id = entries.id
  AND lines.company_id = ?
  AND entries.company_id = ?
  AND entries.reference LIKE '[CHARGE TEST]%'
SQL,
                [
                    $threshold, $accounts['expense'],
                    $threshold, $accounts['bank'],
                    $threshold, $accounts['receivable'],
                    $accounts['revenue'],
                    $companyId, $companyId,
                ]
            );

            DB::statement(
                <<<'SQL'
UPDATE journal_items AS items
SET account_id = CASE
    WHEN entries.entry_number <= ? AND items.debit > 0 THEN CAST(? AS BIGINT)
    WHEN entries.entry_number <= ? AND items.credit > 0 THEN CAST(? AS BIGINT)
    WHEN entries.entry_number > ? AND items.debit > 0 THEN CAST(? AS BIGINT)
    ELSE CAST(? AS BIGINT)
END
FROM journal_entries AS journals
JOIN accounting_entries AS entries
  ON entries.id = journals.source_id
WHERE items.journal_entry_id = journals.id
  AND journals.company_id = ?
  AND journals.source_type = 'load_test'
  AND entries.company_id = ?
  AND entries.reference LIKE '[CHARGE TEST]%'
SQL,
                [
                    $threshold, $accounts['expense'],
                    $threshold, $accounts['bank'],
                    $threshold, $accounts['receivable'],
                    $accounts['revenue'],
                    $companyId, $companyId,
                ]
            );
        });

        Cache::forget("dashboard.overview.{$companyId}");

        $revenue = DB::table('accounting_entry_lines')
            ->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_entry_lines.entry_id')
            ->join('accounts', 'accounts.id', '=', 'accounting_entry_lines.account_id')
            ->where('accounting_entry_lines.company_id', $companyId)
            ->where('accounting_entries.status', 'validated')
            ->where('accounts.class_number', 7)
            ->sum(DB::raw('accounting_entry_lines.credit - accounting_entry_lines.debit'));

        $expenses = DB::table('accounting_entry_lines')
            ->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_entry_lines.entry_id')
            ->join('accounts', 'accounts.id', '=', 'accounting_entry_lines.account_id')
            ->where('accounting_entry_lines.company_id', $companyId)
            ->where('accounting_entries.status', 'validated')
            ->where('accounts.class_number', 6)
            ->sum(DB::raw('accounting_entry_lines.debit - accounting_entry_lines.credit'));

        $this->info("Updated {$entriesCount} fictitious entries for dashboard metrics.");
        $this->line('Fictitious revenue: ' . number_format((float) $revenue, 0, ',', ' ') . ' XOF');
        $this->line('Fictitious expenses: ' . number_format((float) $expenses, 0, ',', ' ') . ' XOF');

        return self::SUCCESS;
    }

    private function accountId(
        int $companyId,
        int $chartId,
        string $number,
        string $name,
        int $classNumber,
        string $type
    ): int {
        $accountId = DB::table('accounts')
            ->where('company_id', $companyId)
            ->where('chart_account_id', $chartId)
            ->where('number', $number)
            ->value('id');

        if ($accountId) {
            return (int) $accountId;
        }

        return DB::table('accounts')->insertGetId([
            'company_id' => $companyId,
            'chart_account_id' => $chartId,
            'number' => $number,
            'name' => $name,
            'class_number' => $classNumber,
            'type' => $type,
            'is_active' => true,
            'is_reconcilable' => $classNumber === 4,
            'is_bank_account' => $classNumber === 5,
            'is_cash_account' => false,
            'is_auxiliary' => false,
            'is_tax_account' => false,
            'opening_balance' => 0,
            'sort_order' => $classNumber,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
