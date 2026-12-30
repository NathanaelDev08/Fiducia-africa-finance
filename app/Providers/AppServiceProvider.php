<?php

namespace App\Providers;

use App\Mail\Transport\AppsScriptTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('apps-script', function (array $config): AppsScriptTransport {
            return new AppsScriptTransport(
                (string) config('services.google_apps_script.url'),
                (string) config('services.google_apps_script.token'),
                (int) config('services.google_apps_script.timeout', 15),
            );
        });

        // ── SÉCURITÉ : HTTPS forcé en production ──
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // ── SÉCURITÉ : limitation de débit anti brute-force ──
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        RateLimiter::for('sensitive', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        Gate::policy(\App\Modules\Sales\Models\SalesInvoice::class, \App\Policies\SalesInvoicePolicy::class);
        Gate::policy(\App\Modules\Purchasing\Models\PurchaseInvoice::class, \App\Policies\PurchaseInvoicePolicy::class);
        Gate::policy(\App\Modules\Treasury\Models\BankStatement::class, \App\Policies\TreasuryPolicy::class);
        Gate::policy(\App\Modules\Treasury\Models\CashRegister::class, \App\Policies\TreasuryPolicy::class);
        Gate::policy(\App\Modules\Assets\Models\Asset::class, \App\Policies\AssetPolicy::class);
        Gate::policy(\App\Modules\Inventory\Models\StockItem::class, \App\Policies\InventoryPolicy::class);
    }
}
