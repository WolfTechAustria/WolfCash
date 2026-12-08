<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konfigurationsbereiche (Geräte, Zahlungsanbieter, Benutzer, …)
 * nur für Admins; Mitarbeiter bekommen 403.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Nur für Admins.');

        return $next($request);
    }
}
