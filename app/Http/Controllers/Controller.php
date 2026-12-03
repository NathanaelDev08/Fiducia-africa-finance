<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected function currentCompany(Request $request): Company
    {
        $company = $request->attributes->get('company');

        abort_unless($company instanceof Company, 403, 'Aucune entreprise active sélectionnée.');

        return $company;
    }
}
