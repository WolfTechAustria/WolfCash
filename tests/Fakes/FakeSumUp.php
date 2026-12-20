<?php

namespace Tests\Fakes;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bildet die genutzten SumUp-Endpunkte im Speicher nach (Http::fake).
 *
 * Terminal: payAtReader() / declineAtReader() simulieren den Gast
 * am Solo. Online: payHostedCheckout() / failHostedCheckout().
 */
class FakeSumUp
{
    /** @var array<string, array{reader_id: string, foreign_transaction_id: ?string, amount: int, currency: string, status: string, return_url: ?string}> */
    public array $readerCheckouts = [];

    /** @var array<string, array<string, mixed>> client_transaction_id => Transaktion */
    public array $transactions = [];

    /** @var array<string, array<string, mixed>> */
    public array $hostedCheckouts = [];

    /** @var list<string> */
    public array $terminated = [];

    /** @var list<string> */
    public array $refunded = [];

    /** @var list<array{pairing_code: string, name: string}> */
    public array $paired = [];

    /** @var list<string> */
    public array $deletedReaders = [];

    public bool $readerOffline = false;

    public bool $failRefund = false;

    /** @var list<array<string, string>> */
    public array $transactionQueries = [];

    /** @var list<array<string, mixed>> */
    public array $tokenRequests = [];

    public int $issuedTokens = 0;

    public bool $failTokenRefresh = false;

    public string $oauthMerchantCode = 'MTEST';

    /** @var array<string, string> gültige API-Keys => Händlercode */
    public array $apiKeyMerchants = ['sup_sk_test' => 'MTEST', 'sup_sk_other' => 'MOTHER'];

    public function install(): self
    {
        config([
            'services.sumup.base_url' => 'https://api.sumup.test',
            'services.sumup.api_key' => 'sup_sk_test',
            'services.sumup.merchant_code' => 'MTEST',
            'services.sumup.affiliate_app_id' => 'at.wolftech.wolfcash',
            'services.sumup.affiliate_key' => 'aff_test',
            'services.sumup.webhook_base_url' => 'https://kassa.example.com',
            'services.sumup.oauth_client_id' => 'cc_test',
            'services.sumup.oauth_client_secret' => 'cs_test',
            'services.sumup.oauth_scopes' => 'payments transactions.history user.profile_readonly',
            'services.sumup.oauth_redirect_uri' => null,
        ]);

        Http::fake(fn (Request $request) => $this->handle($request));

        return $this;
    }

    /**
     * Der Gast zahlt am Terminal: SumUp bucht sofort ab.
     */
    public function payAtReader(string $clientTransactionId, ?int $chargedCents = null, ?int $terminalTipCents = null): void
    {
        $checkout = $this->readerCheckouts[$clientTransactionId];

        $this->readerCheckouts[$clientTransactionId]['status'] = 'successful';

        $this->transactions[$clientTransactionId] = [
            'id' => 'tx_'.$clientTransactionId,
            'transaction_code' => 'TCODE',
            'amount' => ($chargedCents ?? $checkout['amount']) / 100,
            'currency' => $checkout['currency'],
            'status' => 'SUCCESSFUL',
            'client_transaction_id' => $clientTransactionId,
            'foreign_transaction_id' => $checkout['foreign_transaction_id'],
        ];

        // Gast wählt am Terminal ein Trinkgeld: SumUp bucht Betrag + Trinkgeld
        if ($terminalTipCents !== null) {
            $this->transactions[$clientTransactionId]['amount'] = (($chargedCents ?? $checkout['amount']) + $terminalTipCents) / 100;
            $this->transactions[$clientTransactionId]['tip_amount'] = $terminalTipCents / 100;
        }
    }

    public function declineAtReader(string $clientTransactionId): void
    {
        $this->readerCheckouts[$clientTransactionId]['status'] = 'failed';

        $this->transactions[$clientTransactionId] = [
            'id' => 'tx_'.$clientTransactionId,
            'amount' => $this->readerCheckouts[$clientTransactionId]['amount'] / 100,
            'currency' => $this->readerCheckouts[$clientTransactionId]['currency'],
            'status' => 'FAILED',
            'client_transaction_id' => $clientTransactionId,
        ];
    }

    /**
     * Gast zahlt per Tap to Pay am Gerät (SDK in der App).
     *
     * @param  string|null  $foreignTransactionId  null = SumUp übernimmt unsere ID nicht
     */
    public function payWithTapToPay(
        ?string $foreignTransactionId,
        int $amountCents,
        string $transactionCode = 'TTPCODE',
        string $status = 'SUCCESSFUL',
    ): void {
        $id = 'tx_ttp_'.(count($this->transactions) + 1);

        $this->transactions[$id] = [
            'id' => $id,
            'transaction_code' => $transactionCode,
            'amount' => $amountCents / 100,
            'currency' => 'EUR',
            'status' => $status,
            'timestamp' => now()->toIso8601String(),
            'foreign_transaction_id' => $foreignTransactionId,
        ];
    }

    public function payHostedCheckout(string $checkoutId, string $entryMode = 'contactless'): void
    {
        $this->hostedCheckouts[$checkoutId]['status'] = 'PAID';
        $this->hostedCheckouts[$checkoutId]['transactions'] = [[
            'id' => 'tx_'.$checkoutId,
            'status' => 'SUCCESSFUL',
            'amount' => $this->hostedCheckouts[$checkoutId]['amount'],
            'currency' => $this->hostedCheckouts[$checkoutId]['currency'],
            'payment_type' => 'ECOM',
            'entry_mode' => $entryMode,
        ]];
    }

    public function failHostedCheckout(string $checkoutId, string $status = 'FAILED'): void
    {
        $this->hostedCheckouts[$checkoutId]['status'] = $status;
    }

    private function handle(Request $request)
    {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $method = $request->method();

        // Terminal koppeln / entfernen / Status
        if ($method === 'POST' && preg_match('#^/v0\.1/merchants/MTEST/readers$#', $path)) {
            $this->paired[] = ['pairing_code' => $request['pairing_code'], 'name' => $request['name']];

            return Http::response([
                'id' => 'rdr_'.Str::random(8),
                'name' => $request['name'],
                'status' => 'paired',
                'device' => ['identifier' => 'SN123', 'model' => 'virtual-solo'],
            ], 201);
        }

        if ($method === 'DELETE' && preg_match('#^/v0\.1/merchants/MTEST/readers/([^/]+)$#', $path, $m)) {
            $this->deletedReaders[] = $m[1];

            return Http::response(null, 204);
        }

        if ($method === 'GET' && preg_match('#^/v0\.1/merchants/MTEST/readers/([^/]+)/status$#', $path)) {
            return Http::response(['data' => [
                'status' => $this->readerOffline ? 'OFFLINE' : 'ONLINE',
                'state' => 'IDLE',
                'battery_level' => 80,
            ]]);
        }

        // Betrag an das Terminal schicken
        if ($method === 'POST' && preg_match('#^/v0\.1/merchants/MTEST/readers/([^/]+)/checkout$#', $path, $m)) {
            if ($this->readerOffline) {
                return Http::response(['detail' => 'Reader is offline'], 422);
            }

            $clientTransactionId = (string) Str::uuid();

            $this->readerCheckouts[$clientTransactionId] = [
                'reader_id' => $m[1],
                'checkout_id' => 'co_'.$clientTransactionId,
                'foreign_transaction_id' => $request['affiliate']['foreign_transaction_id'] ?? null,
                'amount' => $request['total_amount']['value'],
                'currency' => $request['total_amount']['currency'],
                'status' => 'pending',
                'return_url' => $request['return_url'] ?? null,
                'tip_rates' => $request['tip_rates'] ?? null,
                'tip_timeout' => $request['tip_timeout'] ?? null,
            ];

            return Http::response(['data' => [
                'checkout_id' => 'co_'.$clientTransactionId,
                'client_transaction_id' => $clientTransactionId,
            ]], 201);
        }

        if ($method === 'GET' && preg_match('#^/v0\.1/merchants/MTEST/readers/[^/]+/checkout/co_(.+)$#', $path, $m)) {
            return Http::response(['data' => [
                'status' => $this->readerCheckouts[$m[1]]['status'] ?? 'pending',
            ]]);
        }

        if ($method === 'POST' && preg_match('#^/v0\.1/merchants/MTEST/readers/([^/]+)/terminate$#', $path, $m)) {
            $this->terminated[] = $m[1];

            foreach ($this->readerCheckouts as $id => $checkout) {
                if ($checkout['reader_id'] === $m[1] && $checkout['status'] === 'pending') {
                    $this->readerCheckouts[$id]['status'] = 'cancelled';
                }
            }

            return Http::response(null, 202);
        }

        // Transaktion nachschlagen
        if ($method === 'GET' && $path === '/v2.1/merchants/MTEST/transactions') {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            $this->transactionQueries[] = $query;

            $transaction = collect($this->transactions)->first(function (array $transaction) use ($query): bool {
                foreach ($query as $field => $value) {
                    if (($transaction[$field] ?? null) !== $value) {
                        return false;
                    }
                }

                return $query !== [];
            });

            return $transaction
                ? Http::response($transaction)
                : Http::response(['message' => 'Not found'], 404);
        }

        // Erstatten
        if ($method === 'POST' && preg_match('#^/v1\.0/merchants/MTEST/payments/([^/]+)/refunds$#', $path, $m)) {
            if ($this->failRefund) {
                return Http::response(['message' => 'Refund not possible'], 400);
            }

            $this->refunded[] = $m[1];

            return Http::response(null, 204);
        }

        // OAuth (Tap to Pay)
        if ($method === 'POST' && $path === '/token') {
            $this->tokenRequests[] = $request->data();

            if ($this->failTokenRefresh && $request['grant_type'] === 'refresh_token') {
                return Http::response(['error' => 'invalid_grant'], 400);
            }

            $this->issuedTokens++;

            return Http::response([
                'access_token' => 'at_'.$this->issuedTokens,
                'token_type' => 'Bearer',
                'expires_in' => 3599,
                'refresh_token' => 'rt_'.$this->issuedTokens,
                'scope' => 'payments transactions.history user.profile_readonly',
            ]);
        }

        if ($method === 'GET' && $path === '/v0.1/me') {
            $token = (string) str($request->header('Authorization')[0] ?? '')->after('Bearer ');

            // OAuth-Token der verbundenen App, sonst ein API-Key
            $merchantCode = str_starts_with($token, 'at_')
                ? $this->oauthMerchantCode
                : ($this->apiKeyMerchants[$token] ?? null);

            return $merchantCode
                ? Http::response(['merchant_profile' => ['merchant_code' => $merchantCode]])
                : Http::response(['message' => 'Unauthorized'], 401);
        }

        // Online-Checkout (Self-Order)
        if ($method === 'POST' && $path === '/v0.1/checkouts') {
            $id = 'chk_'.(count($this->hostedCheckouts) + 1);

            $this->hostedCheckouts[$id] = [
                'id' => $id,
                'checkout_reference' => $request['checkout_reference'],
                'amount' => $request['amount'],
                'currency' => $request['currency'],
                'status' => 'PENDING',
                'redirect_url' => $request['redirect_url'],
                'return_url' => $request['return_url'] ?? null,
                'hosted_checkout_url' => 'https://checkout.sumup.test/'.$id,
                // Konto, auf das gebucht wird (mehrere Vereine)
                'merchant_code' => $request['merchant_code'] ?? null,
                'api_key' => (string) str($request->header('Authorization')[0] ?? '')->after('Bearer '),
            ];

            return Http::response($this->hostedCheckouts[$id], 201);
        }

        if ($method === 'GET' && preg_match('#^/v0\.1/checkouts/([^/]+)$#', $path, $m)) {
            return isset($this->hostedCheckouts[$m[1]])
                ? Http::response($this->hostedCheckouts[$m[1]])
                : Http::response(['message' => 'Not found'], 404);
        }

        return Http::response(['message' => "Unerwarteter SumUp-Aufruf: {$method} {$path}"], 500);
    }
}
