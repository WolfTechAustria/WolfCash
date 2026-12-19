<?php

namespace Tests\Feature;

use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Pos\Checkout;
use App\Models\CardPayment;
use App\Models\CardReader;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Services\CardPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * Kartenzahlung am SumUp-Solo-Terminal (Cloud API).
 */
class CardPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    private Table $table;

    private Order $order;

    private OrderItem $beer;

    private OrderItem $soda;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->sumUp = (new FakeSumUp)->install();

        CardReader::create(['sumup_reader_id' => 'rdr_bar', 'name' => 'Bar']);

        $this->table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke']);

        $product = fn (string $name, float $price) => Product::create([
            'name' => $name,
            'price' => $price,
            'available_quantity' => -1,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);

        $this->order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        $this->beer = OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $product('Bier', 5)->id,
            'quantity' => 2,
            'price' => 5,
        ]);

        $this->soda = OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $product('Soda', 3.5)->id,
            'quantity' => 1,
            'price' => 3.5,
        ]);
    }

    private function checkout()
    {
        return Livewire::test(Checkout::class, ['table' => $this->table]);
    }

    private function onlyCardPayment(): CardPayment
    {
        $this->assertSame(1, CardPayment::count());

        return CardPayment::firstOrFail();
    }

    public function test_start_sends_server_side_amount_to_terminal(): void
    {
        $this->checkout()
            ->call('startRemainingCardPayment')
            ->assertHasNoErrors()
            ->assertSet('pendingCardPaymentId', fn ($id) => $id !== null)
            ->assertSee('Kartenzahlung läuft')
            ->assertSee('13,50 €')
            ->assertSee('Terminal „Bar“');

        $cardPayment = $this->onlyCardPayment();
        $checkout = $this->sumUp->readerCheckouts[$cardPayment->sumup_client_transaction_id];

        $this->assertSame(CardPayment::STATUS_PENDING, $cardPayment->status);
        $this->assertSame('rdr_bar', $checkout['reader_id']);
        $this->assertSame(1350, $checkout['amount']);
        $this->assertSame('EUR', $checkout['currency']);
        $this->assertSame($cardPayment->foreign_transaction_id, $checkout['foreign_transaction_id']);
        $this->assertSame('https://kassa.example.com/api/sumup/webhook', $checkout['return_url']);
    }

    public function test_paid_at_terminal_is_booked(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        // Noch nicht bezahlt: bleibt offen.
        $component->call('pollCardPayment')->assertSet('pendingCardPaymentId', $cardPayment->id);

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $component
            ->call('pollCardPayment')
            ->assertHasNoErrors()
            ->assertSet('paymentFinished', true)
            ->assertSet('pendingCardPaymentId', null)
            ->assertDispatched('card-payment-succeeded', amount: '13,50');

        $payment = Payment::sole();

        $this->assertSame(Payment::CARD, $payment->payment_method);
        $this->assertEquals(13.5, (float) $payment->amount);
        $this->assertSame(CardPayment::STATUS_COMPLETED, $cardPayment->fresh()->status);
        $this->assertSame('tx_'.$cardPayment->sumup_client_transaction_id, $cardPayment->fresh()->sumup_transaction_id);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
        $this->assertSame([], $this->sumUp->refunded);
    }

    public function test_selected_card_payment_pays_only_selection(): void
    {
        $component = $this->checkout()
            ->call('addToPayment', $this->beer->id)
            ->call('startSelectedCardPayment');

        $cardPayment = $this->onlyCardPayment();
        $this->assertEquals(5.0, (float) $cardPayment->amount);

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);
        $component->call('pollCardPayment');

        $this->assertEquals(5.0, (float) Payment::sole()->amount);
        $this->assertSame(Order::STATUS_OPEN, $this->order->fresh()->status);
        $this->assertNull($this->soda->fresh()->paid_at);
    }

    public function test_declined_card_leaves_order_open_for_cash(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->sumUp->declineAtReader($cardPayment->sumup_client_transaction_id);

        $component
            ->call('pollCardPayment')
            ->assertHasErrors('payment')
            ->assertSee('Es wurde nichts abgebucht.')
            ->assertSet('pendingCardPaymentId', null);

        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);
        $this->assertSame(0, Payment::count());

        $component
            ->call('payOpen', 'cash')
            ->assertSet('paymentFinished', true);

        $this->assertSame(Payment::CASH, Payment::sole()->payment_method);
    }

    public function test_payment_error_is_shown_as_popup_until_dismissed(): void
    {
        $this->checkout()
            // Tap to Pay ohne SumUp-Verbindung schlägt beim Start fehl.
            ->call('startRemainingCardPayment', 'tap_to_pay')
            ->assertHasErrors('payment')
            ->assertSee('Zahlung nicht abgeschlossen')
            ->assertDontSee('Zahlung abgebrochen')
            ->assertSee('Tap to Pay ist am Server nicht eingerichtet')
            ->call('dismissPaymentError')
            ->assertHasNoErrors('payment')
            ->assertDontSee('Zahlung nicht abgeschlossen');
    }

    public function test_cancel_terminates_checkout_at_terminal(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $component
            ->call('cancelCardPayment')
            ->call('pollCardPayment')
            ->assertHasErrors('payment')
            ->assertSet('pendingCardPaymentId', null)
            ->assertSet('cardPaymentCanceled', true)
            ->assertSee('Zahlung abgebrochen')
            ->assertSee('Es wurde nichts abgebucht.')
            ->call('dismissPaymentError')
            ->assertSet('cardPaymentCanceled', false)
            ->assertDontSee('Zahlung abgebrochen');

        $this->assertSame(['rdr_bar'], $this->sumUp->terminated);
        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);
    }

    public function test_items_paid_in_cash_meanwhile_are_refunded_automatically(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        // Kollege kassiert in der Zwischenzeit das Soda bar.
        $this->checkout()
            ->call('addToPayment', $this->soda->id)
            ->call('paySelected', 'cash');

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $component
            ->call('pollCardPayment')
            ->assertHasErrors('payment')
            ->assertSee('erstattet');

        $this->assertSame(['tx_'.$cardPayment->sumup_client_transaction_id], $this->sumUp->refunded);
        $this->assertSame(CardPayment::STATUS_REFUNDED, $cardPayment->fresh()->status);
        $this->assertSame([Payment::CASH], Payment::pluck('payment_method')->all());
        $this->assertNull($this->beer->fresh()->paid_at);
    }

    public function test_failed_refund_is_flagged_on_dashboard(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->checkout()
            ->call('addToPayment', $this->soda->id)
            ->call('paySelected', 'cash');

        $this->sumUp->failRefund = true;
        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $component->call('pollCardPayment')->assertHasErrors('payment');

        $this->assertSame(CardPayment::STATUS_REQUIRES_ATTENTION, $cardPayment->fresh()->status);

        Livewire::test(Dashboard::class)
            ->assertSee('Kartenzahlung prüfen')
            ->assertSee('tx_'.$cardPayment->sumup_client_transaction_id);
    }

    public function test_charged_amount_mismatch_is_not_booked(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id, chargedCents: 100);

        $component->call('pollCardPayment')->assertHasErrors('payment');

        $this->assertSame(0, Payment::count());
        $this->assertSame(CardPayment::STATUS_REQUIRES_ATTENTION, $cardPayment->fresh()->status);
    }

    public function test_webhook_completes_payment_without_open_checkout_page(): void
    {
        $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $this->postJson('/api/sumup/webhook', [
            'event_type' => 'solo.transaction.updated',
            'id' => 'evt_1',
            'payload' => [
                'client_transaction_id' => $cardPayment->sumup_client_transaction_id,
                'merchant_code' => 'MTEST',
                'status' => 'successful',
            ],
        ])->assertNoContent();

        $this->assertSame(CardPayment::STATUS_COMPLETED, $cardPayment->fresh()->status);
        $this->assertSame(1, Payment::count());
    }

    public function test_webhook_content_alone_is_not_trusted(): void
    {
        $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        // Behauptet "successful", bei SumUp ist aber nichts bezahlt.
        $this->postJson('/api/sumup/webhook', [
            'event_type' => 'solo.transaction.updated',
            'payload' => [
                'client_transaction_id' => $cardPayment->sumup_client_transaction_id,
                'status' => 'successful',
            ],
        ])->assertNoContent();

        $this->assertSame(CardPayment::STATUS_PENDING, $cardPayment->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_duplicate_sync_books_only_once(): void
    {
        $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $service = app(CardPaymentService::class);
        $service->sync($cardPayment);
        $service->sync($cardPayment);

        $this->assertSame(1, Payment::count());
    }

    public function test_offline_terminal_shows_error_and_cash_remains_possible(): void
    {
        $this->sumUp->readerOffline = true;

        $this->checkout()
            ->call('startRemainingCardPayment')
            ->assertHasErrors('payment')
            ->assertSet('pendingCardPaymentId', null)
            ->call('payOpen', 'cash')
            ->assertSet('paymentFinished', true);

        $this->assertSame(CardPayment::STATUS_CANCELED, CardPayment::sole()->status);
    }

    public function test_without_assignment_multiple_terminals_need_a_device(): void
    {
        CardReader::create(['sumup_reader_id' => 'rdr_terrasse', 'name' => 'Terrasse']);

        $this->checkout()
            ->call('startRemainingCardPayment')
            ->assertHasErrors('payment');

        $this->assertSame(0, CardPayment::count());
        $this->assertSame([], $this->sumUp->readerCheckouts);
    }

    public function test_stale_payment_is_terminated_and_late_charge_refunded(): void
    {
        $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = $this->onlyCardPayment();

        $this->travel(CardPaymentService::EXPIRES_AFTER_MINUTES + 1)->minutes();

        app(CardPaymentService::class)->syncPending();

        $this->assertSame(['rdr_bar'], $this->sumUp->terminated);
        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);

        // Gast hat genau beim Abbruch doch noch bezahlt.
        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $this->postJson('/api/sumup/webhook', [
            'payload' => ['client_transaction_id' => $cardPayment->sumup_client_transaction_id],
        ])->assertNoContent();

        $this->assertSame(CardPayment::STATUS_REFUNDED, $cardPayment->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_new_card_payment_replaces_pending_one(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $first = $this->onlyCardPayment();

        $component->call('startRemainingCardPayment');

        $this->assertSame(CardPayment::STATUS_CANCELED, $first->fresh()->status);
        $this->assertSame(1, CardPayment::where('status', CardPayment::STATUS_PENDING)->count());
    }
}
