<?php

namespace App\Http\Controllers\Saas;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:settings');
    }

    public function index(Request $request): Response
    {
        $companies = $request->user()
            ->companies()
            ->wherePivot('is_active', true)
            ->where('companies.is_active', true)
            ->where('companies.is_blocked', false)
            ->orderBy('companies.name')
            ->get();

        return Inertia::render('Saas/Companies/Index', [
            'companies' => $companies,
        ]);
    }

    public function switch(Request $request, Company $company): RedirectResponse
    {
        $user = $request->user();

        abort_unless(
            $company->is_active
                && ! $company->is_blocked
                && $user->companies()
                    ->wherePivot('is_active', true)
                    ->where('companies.is_active', true)
                    ->where('companies.id', $company->id)
                    ->exists(),
            403
        );

        session(['active_company_id' => $company->id]);

        return redirect()->route('dashboard');
    }
}
