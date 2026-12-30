<?php

namespace App\Policies;

class SalesInvoicePolicy extends BaseCompanyModulePolicy
{
    protected function moduleCode(): string
    {
        return 'sales';
    }
}
