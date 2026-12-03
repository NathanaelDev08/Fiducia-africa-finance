<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureSupportAccount
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->is_support_account, 403, 'Accès réservé au personnel de support.');

        return $next($request);
    }
}
