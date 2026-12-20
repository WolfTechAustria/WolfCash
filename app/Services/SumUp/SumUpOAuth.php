<?php

namespace App\Services\SumUp;

use App\Models\Club;
use App\Models\SumUpConnection;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * OAuth-Verbindung zum SumUp-Konto für Tap to Pay.
 *
 * Das SDK in der App braucht ein Zugriffstoken des Händlers. Statt den
 * geheimen API-Key auf die Geräte zu verteilen, verbindet ein Admin das
 * Konto einmal per OAuth; der Server erneuert das Token selbst und gibt
 * freigegebenen Geräten nur das kurzlebige Zugriffstoken (ca. 1 Stunde).
 */
class SumUpOAuth
{
    private const TIMEOUT_SECONDS = 15;

    private const STATE_TTL_SECONDS = 600;

    /*
     * So lange vor Ablauf wird erneuert, damit ein ausgegebenes Token
     * für eine laufende Zahlung sicher reicht.
     */
    private const REFRESH_BEFORE_EXPIRY_SECONDS = 600;

    /**
     * Gespeicherte Vereins-ID (NULL = Standardverein).
     */
    private ?int $clubId = null;

    /**
     * Verbindung des SumUp-Kontos eines Vereins (NULL = Standardverein).
     */
    public function forClub(Club|int|string|null $club): static
    {
        $oauth = clone $this;
        $oauth->clubId = Club::normalizeId($club);

        return $oauth;
    }

    public function clubId(): ?int
    {
        return $this->clubId;
    }

    private function settings(): SumUpSettings
    {
        return app(SumUpSettings::class)->forClub($this->clubId);
    }

    public function isConfigured(): bool
    {
        return filled($this->settings()->get('oauth_client_id'))
            && filled($this->settings()->get('oauth_client_secret'));
    }

    public function connection(): ?SumUpConnection
    {
        return SumUpConnection::forClub($this->clubId);
    }

    public function isConnected(): bool
    {
        return $this->connection() !== null;
    }

    public function redirectUri(): string
    {
        $configured = (string) config('services.sumup.oauth_redirect_uri');

        if ($configured !== '') {
            return $configured;
        }

        // Immer absolut: SumUp akzeptiert nur vollständige URLs.
        $base = rtrim((string) config('services.sumup.webhook_base_url'), '/')
            ?: rtrim((string) config('app.url'), '/');

        return $base.route('sumup.oauth.callback', absolute: false);
    }

    /**
     * Adresse der SumUp-Anmeldung. Der state ist einmalig, 10 Minuten
     * gültig und an den Benutzer gebunden, der die Verbindung startet.
     */
    public function authorizationUrl(User $user): string
    {
        $state = Str::random(40);

        Cache::put(
            $this->stateKey($state),
            ['user' => $user->id, 'club' => $this->clubId],
            self::STATE_TTL_SECONDS
        );

        return $this->baseUrl().'/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->settings()->get('oauth_client_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => config('services.sumup.oauth_scopes'),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Rückkehr von SumUp: Code gegen Tokens tauschen und speichern.
     */
    public function connect(string $code, string $state): SumUpConnection
    {
        $pending = Cache::pull($this->stateKey($state));

        if ($pending === null) {
            throw new SumUpException('Die Anfrage ist ungültig oder abgelaufen. Bitte erneut verbinden.');
        }

        // Der Verein steht im state, nicht in der Rücksprung-Adresse.
        $userId = is_array($pending) ? $pending['user'] : $pending;
        $clubId = is_array($pending) ? ($pending['club'] ?? null) : null;

        if ($clubId !== null && Club::normalizeId($clubId) === null) {
            throw new SumUpException('Der Verein dieser Verbindung existiert nicht mehr.');
        }

        return $this->forClub($clubId)->store($code, $userId);
    }

    private function store(string $code, int $userId): SumUpConnection
    {
        $tokens = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]);

        $merchantCode = $this->merchantCodeFor($tokens['access_token']);
        $expected = (string) $this->settings()->get('merchant_code');

        /*
         * Tap-to-Pay-Zahlungen prüft der Server mit dem API-Key bei
         * diesem Händler nach. Ein anderes Konto würde Zahlungen
         * annehmen, die der Server nie findet.
         */
        if ($expected !== '' && strcasecmp($merchantCode, $expected) !== 0) {
            throw new SumUpException(
                "Das angemeldete SumUp-Konto ({$merchantCode}) ist nicht das eingerichtete Konto ({$expected})."
            );
        }

        return DB::transaction(function () use ($tokens, $merchantCode, $userId): SumUpConnection {
            $this->connections()->delete();

            return SumUpConnection::create([
                'club_id' => $this->clubId,
                'merchant_code' => $merchantCode,
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'] ?? '',
                'access_token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'scopes' => $tokens['scope'] ?? null,
                'connected_by' => $userId,
            ]);
        });
    }

    public function disconnect(): void
    {
        $this->connections()->delete();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<SumUpConnection>
     */
    private function connections()
    {
        return SumUpConnection::query()->when(
            $this->clubId === null,
            fn ($query) => $query->whereNull('club_id'),
            fn ($query) => $query->where('club_id', $this->clubId),
        );
    }

    /**
     * Gültiges Zugriffstoken, bei Bedarf erneuert.
     *
     * @return array{access_token: string, expires_at: Carbon, merchant_code: string}
     */
    public function accessToken(): array
    {
        $connection = $this->connection();

        if (! $connection) {
            throw new SumUpException('Kein SumUp-Konto für Tap to Pay verbunden.');
        }

        if ($this->needsRefresh($connection)) {
            $connection = Cache::lock('sumup-oauth-refresh:'.($this->clubId ?? 'default'), 20)->block(
                15,
                fn () => $this->refresh()
            );
        }

        return [
            'access_token' => $connection->access_token,
            'expires_at' => $connection->access_token_expires_at,
            'merchant_code' => $connection->merchant_code,
        ];
    }

    private function refresh(): SumUpConnection
    {
        // Ein anderer Request hat inzwischen erneuert?
        $connection = $this->connection();

        if (! $connection) {
            throw new SumUpException('Kein SumUp-Konto für Tap to Pay verbunden.');
        }

        if (! $this->needsRefresh($connection)) {
            return $connection;
        }

        if ($connection->refresh_token === '') {
            throw new SumUpException('Die SumUp-Verbindung ist abgelaufen. Bitte im Admin neu verbinden.');
        }

        try {
            $tokens = $this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
            ]);
        } catch (SumUpException $exception) {
            if (in_array($exception->status, [400, 401], true)) {
                throw new SumUpException(
                    'Die SumUp-Verbindung ist abgelaufen. Bitte im Admin neu verbinden.',
                    $exception->status,
                    $exception
                );
            }

            throw $exception;
        }

        $connection->update([
            'access_token' => $tokens['access_token'],
            // SumUp liefert nicht immer ein neues Refresh-Token.
            'refresh_token' => $tokens['refresh_token'] ?? $connection->refresh_token,
            'access_token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
            'scopes' => $tokens['scope'] ?? $connection->scopes,
        ]);

        return $connection->refresh();
    }

    private function needsRefresh(SumUpConnection $connection): bool
    {
        return $connection->access_token_expires_at
            ->lte(now()->addSeconds(self::REFRESH_BEFORE_EXPIRY_SECONDS));
    }

    /**
     * @param  array<string, string>  $params
     * @return array{access_token: string, refresh_token?: string, expires_in?: int, scope?: string}
     */
    private function tokenRequest(array $params): array
    {
        if (! $this->isConfigured()) {
            throw new SumUpException('SumUp-OAuth ist nicht eingerichtet (SUMUP_OAUTH_CLIENT_ID, SUMUP_OAUTH_CLIENT_SECRET).');
        }

        $response = $this->send(fn () => Http::asForm()
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->post($this->baseUrl().'/token', $params + [
                'client_id' => $this->settings()->get('oauth_client_id'),
                'client_secret' => $this->settings()->get('oauth_client_secret'),
            ]));

        $tokens = $response->json() ?? [];

        if (empty($tokens['access_token'])) {
            throw new SumUpException('SumUp hat kein Zugriffstoken geliefert.');
        }

        return $tokens;
    }

    private function merchantCodeFor(string $accessToken): string
    {
        $response = $this->send(fn () => Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->get($this->baseUrl().'/v0.1/me'));

        $merchantCode = (string) ($response->json('merchant_profile.merchant_code') ?? '');

        if ($merchantCode === '') {
            throw new SumUpException('SumUp hat keinen Händlercode geliefert.');
        }

        return $merchantCode;
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw new SumUpException('SumUp ist nicht erreichbar.', previous: $exception);
        }

        if ($response->failed()) {
            throw new SumUpException(
                'SumUp-Fehler '.$response->status().': '
                .($response->json('error_description') ?? $response->json('message') ?? $response->json('error') ?? 'unbekannt'),
                $response->status()
            );
        }

        return $response;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.sumup.base_url'), '/');
    }

    private function stateKey(string $state): string
    {
        return 'sumup-oauth-state:'.hash('sha256', $state);
    }
}
