<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\TenantCompanyAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $supportRequest = $request->attributes->get('support_access_request');
        $company = $request->attributes->get('company');
        $currentCompany = $this->currentCompanyFor($request, $company);

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'isSuperAdmin' => $request->user()?->isSuperAdmin() ?? false,
            ],
            'modulePermissions' => $request->user()?->modules
                ->mapWithKeys(fn ($module): array => [$module->code => [
                    'can_view' => (bool) $module->pivot->can_view,
                    'can_create' => (bool) $module->pivot->can_create,
                    'can_edit' => (bool) $module->pivot->can_edit,
                    'can_delete' => (bool) $module->pivot->can_delete,
                ]])
                ->all() ?? [],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'activation_url' => $request->session()->get('activation_url'),
                'created_user' => $request->session()->get('created_user'),
                'access_message' => $request->session()->get('access_message'),
            ],
            'companies' => $request->user()
                ? app(TenantCompanyAccessService::class)->accessibleCompanies($request->user())
                    ->map(fn (Company $company): array => ['id' => $company->id, 'name' => $company->name])
                    ->all()
                : [],
            'activeCompanyId' => $request->session()->get('active_company_id'),
            'currentCompany' => $currentCompany,
            'locale' => $this->localeFor($currentCompany),
            'homeView' => $this->homeViewFor($request),
            'supportSession' => $supportRequest ? [
                'companyName' => $supportRequest->company?->name,
                'expiresAt' => $supportRequest->expires_at?->toIso8601String(),
            ] : null,
        ];
    }

    private function localeFor(?array $currentCompany): string
    {
        if (! $currentCompany || ! Schema::hasTable('settings')) {
            return 'fr';
        }

        return DB::table('settings')
            ->where('company_id', $currentCompany['id'])
            ->where('key', 'language')
            ->value('value') === 'en'
                ? 'en'
                : 'fr';
    }

    private function currentCompanyFor(Request $request, mixed $activeCompany): ?array
    {
        if ($activeCompany instanceof Company) {
            return ['id' => $activeCompany->id, 'name' => $activeCompany->name];
        }

        $user = $request->user();
        if (! $user) {
            return null;
        }

        $companies = $user->companies()
            ->where('companies.is_active', true)
            ->wherePivot('is_active', true);
        $activeCompanyId = $request->session()->get('active_company_id');

        if ($activeCompanyId) {
            $companies->where('companies.id', $activeCompanyId);
        } else {
            $companies->orderBy('companies.id');
        }

        $company = $companies->first(['companies.id', 'companies.name']);

        return $company ? ['id' => $company->id, 'name' => $company->name] : null;
    }

    private function homeViewFor(Request $request): string
    {
        $user = $request->user();
        $companyId = $request->session()->get('active_company_id');

        if (! $user || ! $companyId || ! Schema::hasTable('dashboard_preferences')) {
            return 'dashboard';
        }

        $stored = DB::table('dashboard_preferences')
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->value('preferences');
        $preferences = is_string($stored) ? json_decode($stored, true) : $stored;

        return is_array($preferences) && ($preferences['home_view'] ?? null) === 'launcher'
            ? 'launcher'
            : 'dashboard';
    }
}
