<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seiten einer ausgeschalteten Funktion sperren (Einstellungen → Funktionen).
 */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(
            Features::enabled($feature),
            403,
            'Die Funktion „'.Features::label($feature).'“ ist ausgeschaltet (Einstellungen → Funktionen).'
        );

        return $next($request);
    }
}
