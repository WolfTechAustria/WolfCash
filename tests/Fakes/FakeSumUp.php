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

    public function install(): self
    {
        config([
            'services.sumup.base_url' => 'https://api.sumup.test',
            'services.sumup.api_key' => 'sup_sk_test',
            'services.sumup.merchant_code' => 'MTEST',
            'services.sumup.affiliate_app_id' => 'at.wolftech.wolfcash',
            'services.sumup.affiliate_key' => 'aff_test',
            'services.sumup.webhook_base_url' => 'https://kassa.example.com',
        ]);

        Http::fake(fn (Request $request) => $this->handle($request));

        return $this;
    }

    /**
     * Der Gast zahlt am Terminal: SumUp bucht sofort ab.
     */
    public function payAtReader(string $clientTransactionId, ?int $chargedCents = null): void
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

            $transaction = $this->transactions[$query['client_transaction_id'] ?? ''] ?? null;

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
