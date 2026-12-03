<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SupportAccessRequest;
use App\Models\User;
use App\Services\SupportAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportAccessRequestController extends Controller
{
    public function approve(Request $request, SupportAccessRequest $supportRequest, SupportAccessService $support)
    {
        $company = $this->authorizeTenantAdmin($request);
        $this->assertSameCompany($supportRequest, $company);

        $support->approve($supportRequest, $request->user());

        return back()->with('success', 'Accès d’assistance approuvé pour une session de 4 heures maximum.');
    }

    public function deny(Request $request, SupportAccessRequest $supportRequest, SupportAccessService $support)
    {
        $company = $this->authorizeTenantAdmin($request);
        $this->assertSameCompany($supportRequest, $company);

        $support->deny($supportRequest, $request->user());

        return back()->with('success', 'Demande d’assistance refusée.');
    }

    public function revoke(Request $request, SupportAccessRequest $supportRequest, SupportAccessService $support)
    {
        $company = $this->authorizeTenantAdmin($request);
        $this->assertSameCompany($supportRequest, $company);
        $support->revoke($supportRequest, $request->user());

        return back()->with('success', 'Accès d’assistance révoqué.');
    }

    private function authorizeTenantAdmin(Request $request): Company
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && ! $actor->is_support_account, 403);
        $company = $request->attributes->get('company');
        abort_unless($company instanceof Company, 409, 'Aucune entreprise active n’est sélectionnée.');

        $isTenantAdmin = DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $actor->id)
            ->where('is_active', true)
            ->whereIn('role', ['admin', 'admin-company'])
            ->exists();
        abort_unless($isTenantAdmin, 403, 'Action réservée à l’administrateur du tenant.');

        return $company;
    }

    private function assertSameCompany(SupportAccessRequest $supportRequest, Company $company): void
    {
        abort_unless($supportRequest->company_id === $company->id, 404);
    }
}
