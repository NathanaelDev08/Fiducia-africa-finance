<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\TenantCompanyAccessService;
use App\Support\TenantAccessContext;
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
            'modulePermissions' => $this->modulePermissionsFor($request),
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
            'homeView' => $this->homeViewFor($request, $currentCompany),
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
            return [
                'id' => $activeCompany->id,
                'name' => $activeCompany->name,
                'currency' => $activeCompany->currency ?: 'XOF',
            ];
        }

        $user = $request->user();
        if (! $user) {
            return null;
        }

        $activeCompanyId = $request->session()->get('active_company_id');
        $companies = app(TenantCompanyAccessService::class)->accessibleCompanies($user);
        $company = $activeCompanyId
            ? $companies->firstWhere('id', (int) $activeCompanyId)
            : ($companies->count() === 1 ? $companies->first() : null);

        return $company ? [
            'id' => $company->id,
            'name' => $company->name,
            'currency' => $company->currency ?: 'XOF',
        ] : null;
    }

    private function homeViewFor(Request $request, ?array $currentCompany): string
    {
        $user = $request->user();
        $companyId = $currentCompany['id'] ?? $request->session()->get('active_company_id');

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

    private function modulePermissionsFor(Request $request): array
    {
        $context = $request->attributes->get('tenant_access');
        if ($context instanceof TenantAccessContext
            && ($context->source === 'cabinet_mandate'
                || ($context->source === 'company_membership'
                    && array_key_exists('modules', $context->permissions)))) {
            return $context->permissions['modules'] ?? [];
        }

        return $request->user()?->modules
            ->mapWithKeys(fn ($module): array => [$module->code => [
                'can_view' => (bool) $module->pivot->can_view,
                'can_create' => (bool) $module->pivot->can_create,
                'can_edit' => (bool) $module->pivot->can_edit,
                'can_delete' => (bool) $module->pivot->can_delete,
            ]])
            ->all() ?? [];
    }
}
