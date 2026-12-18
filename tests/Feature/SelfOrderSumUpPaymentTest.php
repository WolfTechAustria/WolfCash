<?php

namespace Tests\Feature;

use App\Livewire\Admin\Tables\Index as AdminTables;
use App\Livewire\SelfOrder\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductReservation;
use App\Models\SelfOrder;
use App\Models\SelfOrderItem;
use App\Models\Setting;
use App\Models\Table;
use App\Models\TableOrderSession;
use App\Models\User;
use App\Services\SelfOrderPaymentService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * Online-Zahlung der Self-Order über den SumUp Hosted Checkout.
 */
class SelfOrderSumUpPaymentTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    private SelfOrder $selfOrder;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        config(['self_order.base_url' => 'https://kassa.example.com']);

        $this->sumUp = (new FakeSumUp)->install();

        $table = Table::create(['number' => '7', 'name' => 'Tisch 7']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke']);
        $product = Product::create([
            'name' => 'Spritzer',
            'price' => 4.5,
            'available_quantity' => 10,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);

        $session = TableOrderSession::create([
            'table_id' => $table->id,
            'token_hash' => hash('sha256', 'token'),
            'active' => true,
        ]);

        $this->selfOrder = SelfOrder::create([
            'table_order_session_id' => $session->id,
            'table_id' => $table->id,
            'status' => SelfOrder::STATUS_AWAITING_PAYMENT,
            'amount' => 9,
            'currency' => 'EUR',
            'expires_at' => now()->addMinutes(15),
        ]);

        SelfOrderItem::create([
            'self_order_id' => $this->selfOrder->id,
            'product_id' => $product->id,
            'name' => 'Spritzer',
            'quantity' => 2,
            'unit_price' => 4.5,
        ]);

        $stock = app(StockService::class);
        $stock->reserve('self:guest', $product->id, 2);
        $stock->transferToSelfOrder('self:guest', $this->selfOrder);
    }

    private function service(): SelfOrderPaymentService
    {
        return app(SelfOrderPaymentService::class);
    }

    public function test_creates_hosted_checkout_with_server_amount(): void
    {
        $url = $this->service()->createCheckout($this->selfOrder);

        $this->assertSame('https://checkout.sumup.test/chk_1', $url);

        $checkout = $this->sumUp->hostedCheckouts['chk_1'];

        $this->assertEquals(9.0, $checkout['amount']);
        $this->assertSame('EUR', $checkout['currency']);
        $this->assertSame(
            'https://kassa.example.com/self-order/'.$this->selfOrder->id.'/payment/success',
            $checkout['redirect_url']
        );
        $this->assertSame('https://kassa.example.com/api/sumup/webhook', $checkout['return_url']);

        $this->selfOrder->refresh();
        $this->assertSame(SelfOrder::STATUS_PAYMENT_PROCESSING, $this->selfOrder->status);
        $this->assertSame('sumup', $this->selfOrder->payment_provider);
        $this->assertSame('chk_1', $this->selfOrder->provider_payment_id);
    }

    public function test_return_from_paid_checkout_submits_order(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->payHostedCheckout('chk_1', entryMode: 'apple pay');

        Livewire::test(PaymentStatus::class, ['selfOrder' => $this->selfOrder])
            ->assertSee('Bestellung übermittelt');

        $this->selfOrder->refresh();

        $this->assertSame(SelfOrder::STATUS_SUBMITTED, $this->selfOrder->status);
        $this->assertSame('tx_chk_1', $this->selfOrder->provider_payment_intent_id);
        $this->assertSame('apple_pay', $this->selfOrder->payment_wallet);

        $payment = Payment::sole();
        $this->assertSame(Payment::CARD, $payment->payment_method);
        $this->assertEquals(9.0, (float) $payment->amount);
        $this->assertSame(Order::STATUS_PAID, $payment->order->status);
    }

    public function test_paid_self_order_does_not_occupy_table(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->payHostedCheckout('chk_1');
        $this->service()->sync($this->selfOrder->fresh());

        $this->assertSame(SelfOrder::STATUS_SUBMITTED, $this->selfOrder->fresh()->status);

        $table = Table::sole();
        $this->assertNotSame('occupied', $table->status);
        $this->assertNull($table->openOrder);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(AdminTables::class)
            ->assertSee('Frei')
            ->assertDontSee('Belegt');
    }

    public function test_admin_tables_shows_occupied_only_with_open_table_bill(): void
    {
        $table = Table::sole();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        // Altbestand: Status hängt noch auf "belegt", ohne offene Rechnung.
        $table->update(['status' => 'occupied']);
        Livewire::test(AdminTables::class)->assertSee('Frei')->assertDontSee('Belegt');

        Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN, 'source' => Order::SOURCE_POS, 'total' => 0]);
        Livewire::test(AdminTables::class)->assertSee('Belegt');
    }

    public function test_unpaid_checkout_keeps_waiting(): void
    {
        $this->service()->createCheckout($this->selfOrder);

        Livewire::test(PaymentStatus::class, ['selfOrder' => $this->selfOrder])
            ->assertSee('Zahlung wird geprüft');

        $this->assertSame(SelfOrder::STATUS_PAYMENT_PROCESSING, $this->selfOrder->fresh()->status);
        $this->assertSame(0, Order::count());
    }

    public function test_failed_or_expired_checkout_cancels_and_releases_stock(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->failHostedCheckout('chk_1', 'EXPIRED');

        $this->service()->sync($this->selfOrder);

        $this->assertSame(SelfOrder::STATUS_CANCELLED, $this->selfOrder->fresh()->status);
        $this->assertSame(0, ProductReservation::count());
        $this->assertSame(0, Order::count());
    }

    public function test_paid_amount_mismatch_is_not_submitted(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->hostedCheckouts['chk_1']['amount'] = 1.0;
        $this->sumUp->payHostedCheckout('chk_1');

        $this->service()->sync($this->selfOrder);

        $this->assertSame(SelfOrder::STATUS_PAYMENT_PROCESSING, $this->selfOrder->fresh()->status);
        $this->assertSame(0, Order::count());
    }

    public function test_webhook_submits_paid_order(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->payHostedCheckout('chk_1');

        $this->postJson('/api/sumup/webhook', [
            'event_type' => 'CHECKOUT_STATUS_CHANGED',
            'id' => 'chk_1',
        ])->assertNoContent();

        $this->assertSame(SelfOrder::STATUS_SUBMITTED, $this->selfOrder->fresh()->status);
        $this->assertSame(1, Payment::count());

        // Doppelte Zustellung: nichts doppelt.
        $this->postJson('/api/sumup/webhook', ['id' => 'chk_1'])->assertNoContent();
        $this->assertSame(1, Payment::count());
    }

    public function test_scheduler_picks_up_abandoned_payment(): void
    {
        $this->service()->createCheckout($this->selfOrder);
        $this->sumUp->payHostedCheckout('chk_1');

        $this->travel(2)->minutes();

        $this->assertSame(1, $this->service()->syncPending());
        $this->assertSame(SelfOrder::STATUS_SUBMITTED, $this->selfOrder->fresh()->status);
    }
}
