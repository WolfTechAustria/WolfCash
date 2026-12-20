<?php

namespace App\Services\SumUp;

use App\Models\Club;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Schlanker Client für die genutzten Teile der SumUp-API.
 * Schemata laut https://developer.sumup.com/api/openapi.json
 */
class SumUpClient
{
    private const TIMEOUT_SECONDS = 15;

    private ?SumUpSettings $settings = null;

    /**
     * Client für das SumUp-Konto eines Vereins (NULL = Standardverein).
     */
    public function forClub(Club|int|string|null $club): static
    {
        $client = clone $this;
        $client->settings = app(SumUpSettings::class)->forClub($club);

        return $client;
    }

    public function clubId(): ?int
    {
        return $this->settings()->clubId();
    }

    private function settings(): SumUpSettings
    {
        return $this->settings ?? app(SumUpSettings::class);
    }

    public function isConfigured(): bool
    {
        return filled($this->settings()->get('api_key'))
            && filled($this->settings()->get('merchant_code'));
    }

    public function merchantCode(): string
    {
        return (string) $this->settings()->get('merchant_code');
    }

    /*
    |--------------------------------------------------------------------------
    | Solo-Terminals (Cloud API)
    |--------------------------------------------------------------------------
    */

    /**
     * Koppelt ein Solo über den am Gerät angezeigten Pairing-Code.
     *
     * @return array{id: string, name: string, status: string, device: array{identifier: string, model: string}}
     */
    public function createReader(string $pairingCode, string $name): array
    {
        return $this->send('post', $this->merchantPath('/readers'), [
            'pairing_code' => $pairingCode,
            'name' => $name,
        ]);
    }

    public function deleteReader(string $readerId): void
    {
        $this->send('delete', $this->merchantPath('/readers/'.$readerId));
    }

    /**
     * @return array{status: string, state?: string, battery_level?: float, firmware_version?: string}
     */
    public function readerStatus(string $readerId): array
    {
        return $this->send('get', $this->merchantPath('/readers/'.$readerId.'/status'))['data'] ?? [];
    }

    /**
     * Schickt einen Betrag an das Terminal. Die Zahlung ist damit
     * noch nicht abgeschlossen, das Ergebnis kommt asynchron.
     *
     * @return array{checkout_id: ?string, client_transaction_id: string}
     */
    public function createReaderCheckout(
        string $readerId,
        int $amountInCents,
        string $currency,
        string $foreignTransactionId,
        string $description,
        ?string $returnUrl,
        ?array $tipRates = null,
        int $tipTimeout = 60,
    ): array {
        $payload = [
            'total_amount' => [
                'currency' => strtoupper($currency),
                'minor_unit' => 2,
                'value' => $amountInCents,
            ],
            'description' => $description,
            'affiliate' => [
                'app_id' => (string) $this->settings()->get('affiliate_app_id'),
                'key' => (string) $this->settings()->get('affiliate_key'),
                'foreign_transaction_id' => $foreignTransactionId,
            ],
        ];

        if ($returnUrl !== null) {
            $payload['return_url'] = $returnUrl;
        }

        /*
         * Trinkgeld am Terminal: genau drei Prozentsätze als Anteil
         * (0.05 = 5 %); der Gast wählt am Solo, SumUp bucht den
         * Gesamtbetrag ab (tip_amount in der Transaktion).
         */
        if ($tipRates !== null) {
            $payload['tip_rates'] = array_map(fn (int $rate) => round($rate / 100, 2), $tipRates);
            $payload['tip_timeout'] = max(30, min(120, $tipTimeout));
        }

        $data = $this->send(
            'post',
            $this->merchantPath('/readers/'.$readerId.'/checkout'),
            $payload
        )['data'] ?? [];

        if (empty($data['client_transaction_id'])) {
            throw new SumUpException('SumUp hat keine Transaktions-ID geliefert.');
        }

        return [
            'checkout_id' => $data['checkout_id'] ?? null,
            'client_transaction_id' => (string) $data['client_transaction_id'],
        ];
    }

    /**
     * @return array{status: string, total_amount?: array{value: int, currency: string}, payment_failure_reason?: string}
     */
    public function readerCheckout(string $readerId, string $checkoutId): array
    {
        return $this->send(
            'get',
            $this->merchantPath('/readers/'.$readerId.'/checkout/'.$checkoutId)
        )['data'] ?? [];
    }

    /**
     * Bricht die laufende Zahlung am Terminal ab (asynchron,
     * nur solange auf die Karte gewartet wird).
     */
    public function terminateReaderCheckout(string $readerId): void
    {
        $this->send('post', $this->merchantPath('/readers/'.$readerId.'/terminate'));
    }

    /*
    |--------------------------------------------------------------------------
    | Transaktionen
    |--------------------------------------------------------------------------
    */

    /**
     * Sucht eine Transaktion; null, wenn (noch) keine existiert.
     *
     * @param  array{client_transaction_id?: string, foreign_transaction_id?: string, id?: string}  $query
     * @return array<string, mixed>|null
     */
    public function findTransaction(array $query): ?array
    {
        try {
            return $this->send('get', '/v2.1/merchants/'.$this->merchantCode().'/transactions', $query);
        } catch (SumUpException $exception) {
            if ($exception->status === 404) {
                return null;
            }

            throw $exception;
        }
    }

    /**
     * Erstattet eine Transaktion (ohne Betrag vollständig).
     */
    public function refund(string $transactionId, ?int $amountInCents = null): void
    {
        $this->send(
            'post',
            '/v1.0/merchants/'.$this->merchantCode().'/payments/'.$transactionId.'/refunds',
            $amountInCents === null ? [] : ['amount' => $amountInCents]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Online-Checkouts (Self-Order, Hosted Checkout)
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{id: string, status: string, hosted_checkout_url?: string}
     */
    public function createHostedCheckout(
        string $reference,
        float $amount,
        string $currency,
        string $description,
        string $redirectUrl,
        ?string $returnUrl,
        \DateTimeInterface $validUntil,
    ): array {
        $payload = [
            'checkout_reference' => $reference,
            'amount' => round($amount, 2),
            'currency' => strtoupper($currency),
            'merchant_code' => $this->merchantCode(),
            'description' => $description,
            'redirect_url' => $redirectUrl,
            'valid_until' => $validUntil->format(DATE_ATOM),
            'hosted_checkout' => ['enabled' => true],
        ];

        if ($returnUrl !== null) {
            $payload['return_url'] = $returnUrl;
        }

        return $this->send('post', '/v0.1/checkouts', $payload);
    }

    /**
     * @return array{id: string, status: string, amount: float, currency: string, checkout_reference: string, transactions?: list<array<string, mixed>>}
     */
    public function checkout(string $checkoutId): array
    {
        return $this->send('get', '/v0.1/checkouts/'.$checkoutId);
    }

    /**
     * Prüft vor dem Speichern, ob der API-Key gültig ist und zu diesem
     * Händlercode gehört.
     */
    public function verifyCredentials(string $apiKey, string $merchantCode): void
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('services.sumup.base_url'), '/'))
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get('/v0.1/me');
        } catch (ConnectionException $exception) {
            throw new SumUpException('SumUp ist nicht erreichbar.', previous: $exception);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new SumUpException('SumUp lehnt den API-Key ab.', $response->status());
        }

        if ($response->failed()) {
            throw new SumUpException('SumUp-Fehler '.$response->status().' bei der Prüfung.', $response->status());
        }

        $actual = (string) $response->json('merchant_profile.merchant_code');

        if (strcasecmp($actual, $merchantCode) !== 0) {
            throw new SumUpException(
                "Der API-Key gehört zum Händlercode {$actual}, nicht zu {$merchantCode}."
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Intern
    |--------------------------------------------------------------------------
    */

    private function merchantPath(string $path): string
    {
        return '/v0.1/merchants/'.$this->merchantCode().$path;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        if (! $this->isConfigured()) {
            throw new SumUpException('SumUp ist nicht eingerichtet (SUMUP_API_KEY, SUMUP_MERCHANT_CODE).');
        }

        try {
            /** @var Response $response */
            $response = $this->request()->{$method}($path, $data);
        } catch (ConnectionException $exception) {
            throw new SumUpException('SumUp ist nicht erreichbar.', previous: $exception);
        }

        if ($response->failed()) {
            throw new SumUpException(
                'SumUp-Fehler '.$response->status().': '
                .($response->json('message') ?? $response->json('detail') ?? $response->json('title') ?? 'unbekannt'),
                $response->status()
            );
        }

        return $response->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.sumup.base_url'), '/'))
            ->withToken((string) $this->settings()->get('api_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS);
    }
}
