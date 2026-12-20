<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * SumUp-Konto per OAuth verbinden (für Tap to Pay).
 */
class SumUpOAuthController extends Controller
{
    public function redirect(Request $request, SumUpOAuth $oauth): RedirectResponse
    {
        $club = Club::resolve($request->query('club') ?? $request->user()->club_id);

        abort_unless($request->user()->canManageClub($club), 403, 'Nur für Admins dieses Vereins.');

        $oauth = $oauth->forClub($club);

        if (! $oauth->isConfigured()) {
            return redirect()
                ->route('admin.card-readers', $club->is_default ? [] : ['club' => $club->id])
                ->with('error', 'SumUp-OAuth ist nicht eingerichtet (SUMUP_OAUTH_CLIENT_ID, SUMUP_OAUTH_CLIENT_SECRET).');
        }

        return redirect()->away($oauth->authorizationUrl($request->user()));
    }

    /**
     * Rücksprung von SumUp. Läuft über die öffentliche Adresse, auf der
     * der Admin evtl. nicht angemeldet ist: abgesichert über den
     * einmaligen state statt über die Session.
     */
    public function callback(Request $request, SumUpOAuth $oauth, ActivityLogger $activityLogger): RedirectResponse
    {
        $back = redirect()->route('admin.card-readers');

        if ($request->filled('error')) {
            return $back->with('error', 'SumUp-Verbindung abgebrochen: '.$request->string('error_description', $request->string('error')));
        }

        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');

        if ($code === '' || $state === '') {
            return $back->with('error', 'Ungültige Antwort von SumUp.');
        }

        try {
            $connection = $oauth->connect($code, $state);
        } catch (SumUpException $exception) {
            return $back->with('error', 'SumUp-Verbindung fehlgeschlagen: '.$exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $back->with('error', 'SumUp-Verbindung fehlgeschlagen.');
        }

        $club = Club::resolve($connection->club_id);

        $activityLogger->log(
            ActivityLog::SUMUP_CONNECTED,
            "SumUp-Konto {$connection->merchant_code} für Tap to Pay verbunden"
                .(Club::isMulti() ? " ({$club->name})" : ''),
            $connection,
            userId: $connection->connected_by,
        );

        $back = redirect()->route('admin.card-readers', $club->is_default ? [] : ['club' => $club->id]);

        return $back->with('success', "SumUp-Konto {$connection->merchant_code} verbunden. Tap to Pay ist bereit.");
    }
}
