<?php

namespace App\Policies;

class PurchaseInvoicePolicy extends BaseCompanyModulePolicy
{
    protected function moduleCode(): string
    {
        return 'purchasing';
    }
}
