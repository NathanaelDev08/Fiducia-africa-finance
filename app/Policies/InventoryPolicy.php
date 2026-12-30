<?php

namespace App\Policies;

class InventoryPolicy extends BaseCompanyModulePolicy
{
    protected function moduleCode(): string
    {
        return 'inventory';
    }
}
