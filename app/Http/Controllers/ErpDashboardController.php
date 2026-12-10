<?php

namespace App\Http\Controllers;

use App\Modules\Reporting\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class ErpDashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $service): Response
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);
        if (! empty($filters['date_from']) && ! empty($filters['date_to']) && $filters['date_to'] < $filters['date_from']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'date_to' => 'La date de fin doit être égale ou postérieure à la date de début.',
            ]);
        }
        $dateFrom = $filters['date_from'] ?? now()->startOfYear()->toDateString();
        $dateTo = $filters['date_to'] ?? now()->endOfYear()->toDateString();

        // Récupération sécurisée de l'entreprise active
        // On vérifie si elle a bien été bindée par le middleware SetActiveCompany
        $company = app()->bound('current_company') ? app('current_company') : null;

        $data = null;
        if ($company) {
            $data = Cache::remember(
                "dashboard.overview.{$company->id}.{$dateFrom}.{$dateTo}",
                now()->addSeconds(5),
                fn (): array => $service->getOverview($company, $dateFrom, $dateTo)
            );
        }

        $dashboardPreferences = [];
        if (Schema::hasTable('dashboard_preferences')) {
            $storedPreferences = DB::table('dashboard_preferences')
                ->where('user_id', auth()->id())
                ->where('company_id', $company?->id)
                ->value('preferences');

            $decodedPreferences = is_string($storedPreferences)
                ? json_decode($storedPreferences, true)
                : $storedPreferences;
            $dashboardPreferences = is_array($decodedPreferences) ? $decodedPreferences : [];
        }

        return Inertia::render('Dashboard', [
            'company' => $data['company'] ?? [
                'id' => $company?->id,
                'name' => $company?->name ?? '—',
                'currency' => $company?->currency ?? 'FCFA',
            ],
            'metrics' => $data['metrics'] ?? [],
            'alerts' => $data['alerts'] ?? [],
            'generated_at' => $data['generated_at'] ?? now()->toISOString(),
            'recentInvoices' => $data['recent_invoices'] ?? [],
            'recentReceipts' => $data['recent_receipts'] ?? [],
            'recentPurchases' => $data['recent_purchases'] ?? [],
            'erpData' => $data,
            'dashboardPreferences' => $dashboardPreferences,
            'filters' => ['date_from' => $dateFrom, 'date_to' => $dateTo],
        ]);
    }

    public function updatePreferences(Request $request)
    {
        $company = app()->bound('current_company') ? app('current_company') : null;
        abort_unless($company, 403);

        $validated = $request->validate([
            'metrics' => ['required', 'array', 'max:20'],
            'metrics.*' => ['string', 'max:80'],
        ]);

        DB::table('dashboard_preferences')->updateOrInsert(
            ['user_id' => auth()->id(), 'company_id' => $company->id],
            ['preferences' => json_encode(['metrics' => $validated['metrics']]), 'updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('success', 'Préférences du tableau de bord enregistrées.');
    }
}
