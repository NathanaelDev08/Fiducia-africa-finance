<?php

namespace App\Http\Controllers;

use App\Modules\Reporting\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class ErpDashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $service): Response|RedirectResponse
    {
        $company = app()->bound('current_company') ? app('current_company') : null;
        $dashboardPreferences = $this->preferencesFor($request, $company?->id);

        if ($dashboardPreferences['home_view'] === 'launcher' && $request->query('view') !== 'dashboard') {
            return redirect()->route('applications.index');
        }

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

        $data = null;
        if ($company) {
            $data = Cache::remember(
                "dashboard.overview.{$company->id}.{$dateFrom}.{$dateTo}",
                now()->addSeconds(5),
                fn (): array => $service->getOverview($company, $dateFrom, $dateTo)
            );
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
            'metrics' => ['sometimes', 'required_without:home_view', 'array', 'max:20'],
            'metrics.*' => ['string', 'max:80'],
            'home_view' => ['sometimes', 'required_without:metrics', 'in:dashboard,launcher'],
        ]);

        $existing = DB::table('dashboard_preferences')
            ->where('user_id', $request->user()->id)
            ->where('company_id', $company->id)
            ->first();
        $preferences = array_merge(
            $this->decodePreferences($existing?->preferences),
            $validated
        );

        DB::table('dashboard_preferences')->updateOrInsert(
            ['user_id' => $request->user()->id, 'company_id' => $company->id],
            [
                'preferences' => json_encode($preferences),
                'updated_at' => now(),
                'created_at' => $existing?->created_at ?? now(),
            ]
        );

        return back()->with('success', 'Préférences d’affichage enregistrées.');
    }

    /**
     * @return array<string, mixed>
     */
    private function preferencesFor(Request $request, ?int $companyId): array
    {
        if (! $companyId || ! Schema::hasTable('dashboard_preferences')) {
            return ['home_view' => 'dashboard'];
        }

        $stored = DB::table('dashboard_preferences')
            ->where('user_id', $request->user()->id)
            ->where('company_id', $companyId)
            ->value('preferences');
        $preferences = $this->decodePreferences($stored);

        return array_merge(['home_view' => 'dashboard'], $preferences);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePreferences(mixed $value): array
    {
        $preferences = is_string($value) ? json_decode($value, true) : $value;

        return is_array($preferences) ? $preferences : [];
    }
}
