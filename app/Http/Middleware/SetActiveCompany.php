<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetActiveCompany
{
    public function handle(Request $request, Closure $next)
    {
        app()->forgetInstance('current_company');
        $request->attributes->remove('company');
        view()->share('currentCompany', null);

        if (! $request->user()) {
            return $next($request);
        }

        $user = $request->user();
        $companies = $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.is_active', true)
            ->orderBy('companies.id')
            ->get();

        if ($companies->isEmpty()) {
            if ($request->session()->has('active_company_id')) {
                auth()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/login')->withErrors([
                    'email' => 'Votre accès à cette entreprise n’est plus actif. Reconnectez-vous.',
                ]);
            }

            return $next($request);
        }

        $activeCompanyId = $request->session()->get('active_company_id');
        $activeCompany = $activeCompanyId === null
            ? $companies->first()
            : $companies->firstWhere('id', (int) $activeCompanyId);

        if (! $activeCompany) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors([
                'email' => 'Votre accès à cette entreprise n’est plus actif. Reconnectez-vous.',
            ]);
        }

        $request->session()->put('active_company_id', $activeCompany->id);
        $request->attributes->set('company', $activeCompany);
        app()->instance('current_company', $activeCompany);
        view()->share('currentCompany', $activeCompany);

        return $next($request);
    }
}
