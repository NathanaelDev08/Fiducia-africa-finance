<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductionLoadTest extends Command
{
    protected $signature = 'load-test:run
        {--rows=100000 : Number of accounting entries}
        {--batch=1000 : Rows per insert batch}
        {--confirm= : Required production confirmation token}
        {--purge : Purge the load-test company after benchmarks}';

    protected $description = 'Create and benchmark clearly marked fictitious accounting data';

    public function handle(): int
    {
        $rows = max(1, (int) $this->option('rows'));
        $batchSize = max(1, min(5000, (int) $this->option('batch')));
        $production = config('app.env') === 'production';

        if ($production && $this->option('confirm') !== 'LOAD_TEST_PRODUCTION') {
            $this->error('Production blocked: use --confirm=LOAD_TEST_PRODUCTION');
            return self::FAILURE;
        }

        $runId = Str::upper(Str::random(8));
        $company = Company::create([
            'name' => "[CHARGE TEST] {$runId}",
            'slug' => 'charge-test-' . Str::lower($runId),
            'short_name' => 'CHARGE TEST',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
            'is_blocked' => true,
        ]);

        $this->info("Load-test company created: {$company->name} (ID {$company->id})");

        DB::table('chart_accounts')->insert([
            'company_id' => $company->id,
            'name' => '[CHARGE TEST] Plan',
            'slug' => 'charge-test-plan-' . Str::lower($runId),
            'standard' => 'SYSCOHADA',
            'version' => 'TEST',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chartId = DB::table('chart_accounts')->where('company_id', $company->id)->value('id');

        $expenseAccountId = $this->createAccount($company->id, $chartId, '600000', '[CHARGE TEST] Charges', 6, 'expense');
        $bankAccountId = $this->createAccount($company->id, $chartId, '521000', '[CHARGE TEST] Banque', 5, 'bank');
        $receivableAccountId = $this->createAccount($company->id, $chartId, '411000', '[CHARGE TEST] Client', 4, 'customer');
        $revenueAccountId = $this->createAccount($company->id, $chartId, '701000', '[CHARGE TEST] Produits', 7, 'revenue');

        $fiscalYearId = DB::table('fiscal_years')->insertGetId([
            'company_id' => $company->id,
            'name' => '[CHARGE TEST] 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $periodId = DB::table('periods')->insertGetId([
            'company_id' => $company->id,
            'fiscal_year_id' => $fiscalYearId,
            'name' => '[CHARGE TEST] Décembre',
            'number' => 12,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $journalId = DB::table('journals')->insertGetId([
            'company_id' => $company->id,
            'code' => 'LT',
            'name' => '[CHARGE TEST] Opérations',
            'type' => 'misc',
            'next_number' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $startedAt = microtime(true);
        $bar = $this->output->createProgressBar(ceil($rows / $batchSize));
        $bar->start();

        for ($start = 1; $start <= $rows; $start += $batchSize) {
            $count = min($batchSize, $rows - $start + 1);
            $entries = [];
            $entryNumbers = [];

            for ($offset = 0; $offset < $count; $offset++) {
                $number = $start + $offset;
                $entryNumber = 'LT-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                $entryNumbers[] = $entryNumber;
                $entries[] = [
                    'company_id' => $company->id,
                    'journal_id' => $journalId,
                    'period_id' => $periodId,
                    'entry_number' => $entryNumber,
                    'reference' => "[CHARGE TEST] {$number}",
                    'entry_date' => '2026-12-01',
                    'description' => "[CHARGE TEST] Écriture factice {$number}",
                    'status' => 'validated',
                    'is_locked' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('accounting_entries')->insert($entries);

            $ids = DB::table('accounting_entries')
                ->where('company_id', $company->id)
                ->whereIn('entry_number', $entryNumbers)
                ->pluck('id', 'entry_number');

            $journalEntries = [];
            foreach ($entryNumbers as $entryNumber) {
                $accountingEntryId = $ids->get($entryNumber);
                if (! $accountingEntryId) {
                    continue;
                }
                $number = (int) substr($entryNumber, 3);
                $isExpense = $number <= intdiv($rows, 2);
                $journalEntries[] = [
                    'company_id' => $company->id,
                    'journal_id' => $journalId,
                    'entry_date' => '2026-12-01',
                    'reference' => "[CHARGE TEST] {$number}",
                    'description' => "[CHARGE TEST] Écriture factice {$number}",
                    'status' => 'posted',
                    'source_type' => 'load_test',
                    'source_id' => $accountingEntryId,
                    'total_debit' => 1000,
                    'total_credit' => 1000,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            DB::table('journal_entries')->insert($journalEntries);

            $journalIds = DB::table('journal_entries')
                ->where('company_id', $company->id)
                ->where('source_type', 'load_test')
                ->whereIn('source_id', $ids->values())
                ->pluck('id', 'source_id');

            $lines = [];
            $journalLines = [];
            foreach ($entryNumbers as $entryNumber) {
                $entryId = $ids->get($entryNumber);
                if (! $entryId) {
                    continue;
                }
                $number = (int) substr($entryNumber, 3);
                $isExpense = $number <= intdiv($rows, 2);
                $debitAccountId = $isExpense ? $expenseAccountId : $receivableAccountId;
                $creditAccountId = $isExpense ? $bankAccountId : $revenueAccountId;
                $lines[] = [
                    'company_id' => $company->id,
                    'entry_id' => $entryId,
                    'account_id' => $debitAccountId,
                    'description' => '[CHARGE TEST] Débit',
                    'debit' => 1000,
                    'credit' => 0,
                    'sort_order' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $lines[] = [
                    'company_id' => $company->id,
                    'entry_id' => $entryId,
                    'account_id' => $creditAccountId,
                    'description' => '[CHARGE TEST] Crédit',
                    'debit' => 0,
                    'credit' => 1000,
                    'sort_order' => 2,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $journalEntryId = $journalIds->get($entryId);
                if ($journalEntryId) {
                    $journalLines[] = [
                        'journal_entry_id' => $journalEntryId,
                        'account_id' => $debitAccountId,
                        'description' => '[CHARGE TEST] Débit',
                        'debit' => 1000,
                        'credit' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $journalLines[] = [
                        'journal_entry_id' => $journalEntryId,
                        'account_id' => $creditAccountId,
                        'description' => '[CHARGE TEST] Crédit',
                        'debit' => 0,
                        'credit' => 1000,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach (array_chunk($lines, 1000) as $lineBatch) {
                DB::table('accounting_entry_lines')->insert($lineBatch);
            }
            foreach (array_chunk($journalLines, 1000) as $lineBatch) {
                DB::table('journal_items')->insert($lineBatch);
            }

            $bar->advance();
        }
        $bar->finish();

        $duration = round(microtime(true) - $startedAt, 3);
        $this->newLine(2);
        $this->info("Inserted: {$rows} entries and " . ($rows * 2) . ' lines');
        $this->info("Insertion duration: {$duration}s");

        $benchmarks = [
            'count_entries' => fn () => DB::table('accounting_entries')
                ->where('company_id', $company->id)
                ->count(),
            'aggregate_entries' => fn () => DB::table('accounting_entries')
                ->where('company_id', $company->id)
                ->where('status', 'draft')
                ->selectRaw('COUNT(*) as entries, MIN(entry_date) as first_date, MAX(entry_date) as last_date')
                ->first(),
            'join_aggregate' => fn () => DB::table('accounting_entry_lines')
                ->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_entry_lines.entry_id')
                ->where('accounting_entry_lines.company_id', $company->id)
                ->selectRaw('COUNT(*) as lines, SUM(debit) as debit, SUM(credit) as credit')
                ->first(),
            'paginate_entries' => fn () => DB::table('accounting_entries')
                ->where('company_id', $company->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'entry_number', 'entry_date', 'description']),
        ];

        foreach ($benchmarks as $name => $benchmark) {
            $benchmarkStart = microtime(true);
            $value = $benchmark();
            $elapsed = round((microtime(true) - $benchmarkStart) * 1000, 2);
            $this->line("{$name}: {$elapsed} ms");

            if (is_object($value) && isset($value->entries)) {
                $this->line("  entries={$value->entries}");
            } elseif (is_object($value) && isset($value->lines)) {
                $this->line("  lines={$value->lines}");
            }
        }

        $results = [
            'run_id' => $runId,
            'company_id' => $company->id,
            'company_name' => $company->name,
            'rows_requested' => $rows,
            'entries_inserted' => $rows,
            'lines_inserted' => $rows * 2,
            'insertion_seconds' => $duration,
            'environment' => config('app.env'),
            'database' => config('database.default'),
            'created_at' => now()->toISOString(),
        ];
        file_put_contents(
            storage_path("logs/load-test-{$runId}.json"),
            json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        if ($this->option('purge')) {
            $company->forceDelete();
            $this->warn("Purged load-test company ID {$company->id}");
        } else {
            $this->warn("Data remains under company ID {$company->id}. Purge with: php artisan load-test:purge --company={$company->id}");
        }

        return self::SUCCESS;
    }

    private function createAccount(
        int $companyId,
        int $chartId,
        string $number,
        string $name,
        int $classNumber,
        string $type
    ): int {
        $existingId = DB::table('accounts')
            ->where('company_id', $companyId)
            ->where('chart_account_id', $chartId)
            ->where('number', $number)
            ->value('id');

        if ($existingId) {
            return (int) $existingId;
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
