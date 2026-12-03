<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    /** Liste JSON des entreprises autorisées pour l'utilisateur connecté */
    public function index(Request $request)
    {
        return response()->json(
            $request->user()->companies()
                ->wherePivot('is_active', true)
                ->where('companies.is_active', true)
                ->where('companies.is_blocked', false)
                ->orderBy('companies.name')
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'role' => $c->pivot->role ?? 'admin',
                ])
        );
    }

    /** Changement d'entreprise active — REFUSE si non autorisée */
    public function switch(Request $request, Company $company)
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
            403,
            'Accès non autorisé à cette entreprise.'
        );

        session(['active_company_id' => $company->id]);

        return back()->with('success', 'Entreprise active : '.$company->name);
    }
}
