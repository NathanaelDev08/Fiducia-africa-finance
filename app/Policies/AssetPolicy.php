<?php

namespace App\Policies;

class AssetPolicy extends BaseCompanyModulePolicy
{
    protected function moduleCode(): string
    {
        return 'assets';
    }
}
