<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class CompanyUsageService
{
    public function companies(): Builder
    {
        $since = now()->subDays(30);

        return Company::query()
            ->withCount([
                'users',
                'users as active_users_count' => fn ($query) => $query
                    ->where('users.is_active', true)
                    ->where('company_user.is_active', true),
                'users as pending_activation_count' => fn ($query) => $query
                    ->whereNull('users.email_verified_at')
                    ->where('company_user.is_active', true),
                'employees',
                'payslips',
                'clients',
                'salesInvoices',
            ])
            ->addSelect([
                'active_users_30d' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                    ->selectRaw('COUNT(DISTINCT telemetry_events.user_id)')
                    ->whereColumn('telemetry_events.company_id', 'companies.id')
                    ->whereNotNull('telemetry_events.user_id')
                    ->where('telemetry_events.occurred_at', '>=', $since)),
                'page_views_30d' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('telemetry_events.company_id', 'companies.id')
                    ->where('telemetry_events.event_name', 'page_view')
                    ->where('telemetry_events.occurred_at', '>=', $since)),
                'last_activity_at' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                    ->selectRaw('MAX(telemetry_events.occurred_at)')
                    ->whereColumn('telemetry_events.company_id', 'companies.id')),
                'open_support_requests_count' => DB::table('support_access_requests')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('support_access_requests.company_id', 'companies.id')
                    ->where(function ($query) {
                        $query->where('support_access_requests.status', 'pending')
                            ->orWhere(fn ($query) => $query
                                ->where('support_access_requests.status', 'approved')
                                ->where('support_access_requests.approval_expires_at', '>', now()))
                            ->orWhere(fn ($query) => $query
                                ->where('support_access_requests.status', 'active')
                                ->where('support_access_requests.expires_at', '>', now()));
                    }),
            ])
            ->with(['subscriptions' => fn ($query) => $query
                ->whereIn('status', ['active', 'trial'])
                ->with('plan')
                ->latest('starts_at')
                ->limit(1)]);
    }

    public function overview(): array
    {
        $since = now()->subDays(30);

        return [
            'companies_total' => Company::count(),
            'companies_active' => Company::where('is_active', true)->count(),
            'companies_suspended' => Company::where('is_active', false)->count(),
            'companies_active_30d' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                ->whereNotNull('company_id')
                ->where('occurred_at', '>=', $since))
                ->distinct()
                ->count('company_id'),
            'active_users_30d' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                ->whereNotNull('company_id')
                ->whereNotNull('user_id')
                ->where('occurred_at', '>=', $since))
                ->distinct()
                ->count('user_id'),
            'page_views_30d' => $this->excludeSupportAccounts(DB::table('telemetry_events')
                ->where('event_name', 'page_view')
                ->where('occurred_at', '>=', $since))
                ->count(),
            'active_subscriptions' => DB::table('subscriptions')
                ->whereIn('status', ['active', 'trial'])
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->distinct()
                ->count('company_id'),
            'pending_activations' => DB::table('company_user')
                ->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.is_active', true)
                ->whereNull('users.email_verified_at')
                ->distinct()
                ->count('users.id'),
            'open_support_requests' => DB::table('support_access_requests')
                ->where(function ($query) {
                    $query->where('status', 'pending')
                        ->orWhere(fn ($query) => $query->where('status', 'approved')->where('approval_expires_at', '>', now()))
                        ->orWhere(fn ($query) => $query->where('status', 'active')->where('expires_at', '>', now()));
                })
                ->count(),
        ];
    }

    private function excludeSupportAccounts(QueryBuilder $query): QueryBuilder
    {
        return $query->whereNotExists(fn (QueryBuilder $supportUsers) => $supportUsers
            ->selectRaw('1')
            ->from('users')
            ->whereColumn('users.id', 'telemetry_events.user_id')
            ->where('users.is_support_account', true));
    }
}
