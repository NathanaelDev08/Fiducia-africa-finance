<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncLoadTestEntries extends Command
{
    protected $signature = 'load-test:sync
        {--company= : Load-test company ID}
        {--confirm= : Required confirmation token}';

    protected $description = 'Expose load-test accounting_entries in the real accounting interface';

    public function handle(): int
    {
        $companyId = (int) $this->option('company');
        $company = Company::withTrashed()->find($companyId);

        if (! $company || ! str_starts_with($company->name, '[CHARGE TEST]')) {
            $this->error('Refusing to sync: company is missing or is not marked as a load test.');
            return self::FAILURE;
        }

        if ($this->option('confirm') !== 'SYNC_LOAD_TEST') {
            $this->error('Sync blocked: use --confirm=SYNC_LOAD_TEST');
            return self::FAILURE;
        }

        $sourceCount = DB::table('accounting_entries')
            ->where('company_id', $companyId)
            ->count();

        if ($sourceCount === 0) {
            $this->warn('No accounting_entries found for this load-test company.');
            return self::SUCCESS;
        }

        DB::statement(
            <<<'SQL'
INSERT INTO journal_entries (
    company_id, journal_id, entry_date, reference, description, status,
    source_type, source_id, total_debit, total_credit, created_at, updated_at
)
SELECT
    ae.company_id, ae.journal_id, ae.entry_date, ae.reference, ae.description, 'posted',
    'load_test', ae.id, 1000, 1000, COALESCE(ae.created_at, NOW()), NOW()
FROM accounting_entries ae
WHERE ae.company_id = ?
  AND NOT EXISTS (
      SELECT 1
      FROM journal_entries je
      WHERE je.source_type = 'load_test'
        AND je.source_id = ae.id
  )
SQL,
            [$companyId]
        );

        DB::statement(
            <<<'SQL'
INSERT INTO journal_items (
    journal_entry_id, account_id, description, debit, credit, created_at, updated_at
)
SELECT
    je.id, ael.account_id, ael.description, ael.debit, ael.credit, NOW(), NOW()
FROM accounting_entry_lines ael
JOIN journal_entries je
  ON je.source_type = 'load_test'
 AND je.source_id = ael.entry_id
WHERE ael.company_id = ?
  AND NOT EXISTS (
      SELECT 1
      FROM journal_items ji
      WHERE ji.journal_entry_id = je.id
  )
SQL,
            [$companyId]
        );

        $visibleCount = DB::table('journal_entries')
            ->where('company_id', $companyId)
            ->where('source_type', 'load_test')
            ->count();

        $this->info("Synchronized {$visibleCount} load-test entries into the accounting interface.");

        return self::SUCCESS;
    }
}
