<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCabinetMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless(
            $user
                && ($user->type ?? null) === 'CABINET'
                && $user->cabinets()
                    ->wherePivot('is_active', true)
                    ->where('cabinets.status', 'active')
                    ->exists(),
            403,
        );

        return $next($request);
    }
}
