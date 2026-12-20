<?php

namespace App\Http\Middleware;

use App\Support\LocalNetwork;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bei Zugriff über das lokale Netz (http://<private IPv4>) darf das
 * Session-Cookie nicht Secure sein, sonst verwirft der Browser es und
 * die Mobile-App landet nach dem Login auf der Freigabe-Seite.
 *
 * Bei öffentlichem Zugriff mit HTTPS-APP_URL werden alle erzeugten
 * Adressen auf https gesetzt. Hinter dem HTTPS-Proxy (FRP) kommt die
 * Anfrage sonst als http an, Laravel erzeugt http://host:443/…, und
 * iOS (App Transport Security) blockiert z. B. Livewire-Redirects.
 *
 * Muss vor StartSession laufen (siehe bootstrap/app.php).
 */
class AllowLocalNetworkHttp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (LocalNetwork::isPrivateHost($request->getHost())) {
            config(['session.secure' => false]);
        } elseif (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');

            /*
             * Auch die Anfrage selbst als https behandeln: Signierte
             * Adressen (z. B. Livewire-Datei-Upload) werden mit https
             * erzeugt und gegen die Adresse der Anfrage geprüft. Ohne
             * das wäre sie http://host:443/… und jede Signatur ungültig.
             */
            if (! $request->isSecure()) {
                $request->headers->set('X-Forwarded-Proto', 'https');
                $request->headers->set('X-Forwarded-Port', '443');
                $request->server->set('HTTPS', 'on');
            }
        }

        return $next($request);
    }
}
