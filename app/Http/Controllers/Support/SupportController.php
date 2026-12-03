<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SupportAccessRequest;
use App\Services\CompanyUsageService;
use App\Services\SupportAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupportController extends Controller
{
    public function dashboard(Request $request, CompanyUsageService $usage, SupportAccessService $support)
    {
        SupportAccessRequest::query()
            ->where('support_user_id', $request->user()->id)
            ->where('status', 'active')
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (SupportAccessRequest $supportRequest) => $support->expire($supportRequest));
        SupportAccessRequest::query()
            ->where('support_user_id', $request->user()->id)
            ->where('status', 'approved')
            ->where('approval_expires_at', '<=', now())
            ->get()
            ->each(fn (SupportAccessRequest $supportRequest) => $support->expireApproval($supportRequest));

        return Inertia::render('Support/Dashboard', [
            'companies' => $usage->companies()
                ->where('companies.is_active', true)
                ->orderBy('companies.name')
                ->paginate(20),
            'requests' => SupportAccessRequest::query()
                ->with(['company', 'approvedBy'])
                ->where('support_user_id', $request->user()->id)
                ->latest('requested_at')
                ->limit(20)
                ->get(),
            'metrics' => $usage->overview(),
        ]);
    }

    public function requestAccess(Request $request, Company $company, SupportAccessService $support)
    {
        abort_unless($company->is_active && ! $company->is_blocked, 404);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        try {
            $result = $support->requestAccess($request->user(), $company, $validated['reason']);
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            $result['email_sent'] ? 'success' : 'error',
            $result['email_sent']
                ? "Demande envoyée aux administrateurs de {$company->name}."
                : "Demande enregistrée, mais aucun administrateur actif n’a pu être notifié. Contactez l’entreprise pour qu’elle consulte son espace Paramètres.",
        );
    }

    public function startSession(SupportAccessRequest $supportRequest, Request $request, SupportAccessService $support)
    {
        $supportRequest = $support->startSession($supportRequest, $request->user());
        $request->session()->put([
            'support_access_request_id' => $supportRequest->id,
            'active_company_id' => $supportRequest->company_id,
        ]);

        return redirect()->route('dashboard');
    }

    public function resumeSession(SupportAccessRequest $supportRequest, Request $request, SupportAccessService $support)
    {
        $supportRequest = $support->resumeSession($supportRequest, $request->user());
        $request->session()->put([
            'support_access_request_id' => $supportRequest->id,
            'active_company_id' => $supportRequest->company_id,
        ]);

        return redirect()->route('dashboard');
    }

    public function endSession(Request $request, SupportAccessService $support)
    {
        $supportRequest = $request->attributes->get('support_access_request');
        abort_unless($supportRequest instanceof SupportAccessRequest, 404);
        $support->endSession($supportRequest, $request->user());
        $request->session()->forget(['support_access_request_id', 'active_company_id']);

        return redirect()->route('support.dashboard')->with('status', 'Session d’assistance terminée.');
    }
}
