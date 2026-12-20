<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bereiche, die auch Vereins-Admins bedienen (Vereinsdaten, SumUp des
 * eigenen Vereins). Welcher Verein bearbeitet werden darf, prüft die
 * jeweilige Seite (User::canManageClub()).
 */
class EnsureUserIsClubAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isAnyAdmin(), 403, 'Nur für Admins.');

        return $next($request);
    }
}
