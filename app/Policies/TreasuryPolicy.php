<?php

namespace App\Policies;

class TreasuryPolicy extends BaseCompanyModulePolicy
{
    protected function moduleCode(): string
    {
        return 'treasury';
    }
}
