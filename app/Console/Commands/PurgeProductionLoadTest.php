<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class PurgeProductionLoadTest extends Command
{
    protected $signature = 'load-test:purge
        {--company= : Load-test company ID}
        {--confirm= : Required purge confirmation token}';

    protected $description = 'Purge a clearly marked fictitious load-test company';

    public function handle(): int
    {
        $companyId = (int) $this->option('company');
        $company = Company::withTrashed()->find($companyId);

        if (! $company || ! str_starts_with($company->name, '[CHARGE TEST]')) {
            $this->error('Refusing to purge: company is missing or is not marked as a load test.');
            return self::FAILURE;
        }

        if ($this->option('confirm') !== 'PURGE_LOAD_TEST') {
            $this->error('Purge blocked: use --confirm=PURGE_LOAD_TEST');
            return self::FAILURE;
        }

        $company->forceDelete();
        $this->info("Purged load-test company {$companyId}: {$company->name}");

        return self::SUCCESS;
    }
}
