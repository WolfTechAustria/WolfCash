<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Index as Settings;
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
use App\Models\User;
use App\Services\CashCountService;
use App\Services\DailyClosingService;
use App\Services\DailySummaryReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * Trinkgeld bei Kartenzahlung: in der Kassa eingegeben oder vom Gast
 * am SumUp-Terminal gewählt.
 */
class TipsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    private Table $table;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->sumUp = (new FakeSumUp)->install();

        CardReader::create(['sumup_reader_id' => 'rdr_bar', 'name' => 'Bar']);

        $this->table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke']);
        $beer = Product::create([
            'name' => 'Bier', 'price' => 5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $category->id,
        ]);

        $this->order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $beer->id,
            'quantity' => 2,
            'price' => 6.75,
        ]);
    }

    private function checkout()
    {
        return Livewire::test(Checkout::class, ['table' => $this->table]);
    }

    public function test_tip_entered_at_pos_is_charged_and_booked_separately(): void
    {
        $component = $this->checkout()
            ->call('openTip')
            ->set('tipInput', '1,50')
            ->call('applyTip')
            ->assertHasNoErrors()
            ->assertSet('tip', 1.5)
            ->call('startRemainingCardPayment')
            ->assertSee('15,00 €');

        $cardPayment = CardPayment::sole();
        $checkout = $this->sumUp->readerCheckouts[$cardPayment->sumup_client_transaction_id];

        $this->assertSame(1500, $checkout['amount']);
        $this->assertNull($checkout['tip_rates']);
        $this->assertEquals(13.5, (float) $cardPayment->amount);
        $this->assertEquals(1.5, (float) $cardPayment->tip_amount);

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);

        $component->call('pollCardPayment')
            ->assertSet('paymentFinished', true)
            ->assertSet('tip', 0.0);

        $payment = Payment::sole();
        $this->assertEquals(13.5, (float) $payment->amount);
        $this->assertEquals(1.5, (float) $payment->tip_amount);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
    }

    public function test_round_up_sets_tip_to_difference(): void
    {
        $this->checkout()
            ->assertSet('tipRoundUpOptions', [14.0, 15.0, 20.0])
            ->call('setTipTotal', 20)
            ->assertSet('tip', 6.5)
            ->call('clearTip')
            ->assertSet('tip', 0.0)
            ->set('tipInput', '600')
            ->call('applyTip')
            ->assertHasErrors('tipInput');
    }

    public function test_tip_button_hidden_when_disabled(): void
    {
        Setting::putValue(Setting::TIPS_ENABLED, false);

        $this->checkout()
            ->assertDontSee('Aufrunden auf')
            ->call('openTip')
            ->assertSet('showTip', false);
    }

    public function test_terminal_tip_is_requested_and_booked(): void
    {
        Setting::putValue(Setting::TERMINAL_TIPS_ENABLED, true);
        Setting::putValue(Setting::TERMINAL_TIP_RATES, '5,10,20');

        $component = $this->checkout()->call('startRemainingCardPayment');

        $cardPayment = CardPayment::sole();
        $checkout = $this->sumUp->readerCheckouts[$cardPayment->sumup_client_transaction_id];

        $this->assertTrue($cardPayment->terminal_tip);
        $this->assertSame(1350, $checkout['amount']);
        $this->assertEquals([0.05, 0.1, 0.2], $checkout['tip_rates']);
        $this->assertSame(60, $checkout['tip_timeout']);

        // Gast wählt 10 % am Terminal
        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id, terminalTipCents: 135);

        $component->call('pollCardPayment')->assertSet('paymentFinished', true);

        $payment = Payment::sole();
        $this->assertEquals(13.5, (float) $payment->amount);
        $this->assertEquals(1.35, (float) $payment->tip_amount);
        $this->assertSame([], $this->sumUp->refunded);
    }

    public function test_terminal_is_not_asked_when_tip_was_entered_at_pos(): void
    {
        Setting::putValue(Setting::TERMINAL_TIPS_ENABLED, true);

        $this->checkout()->call('setTipTotal', 15)->call('startRemainingCardPayment');

        $cardPayment = CardPayment::sole();

        $this->assertFalse($cardPayment->terminal_tip);
        $this->assertNull($this->sumUp->readerCheckouts[$cardPayment->sumup_client_transaction_id]['tip_rates']);
    }

    public function test_higher_charge_without_terminal_tip_is_not_booked(): void
    {
        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = CardPayment::sole();

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id, terminalTipCents: 200);

        $component->call('pollCardPayment')->assertHasErrors('payment');

        $this->assertSame(0, Payment::count());
        $this->assertSame(CardPayment::STATUS_REQUIRES_ATTENTION, $cardPayment->fresh()->status);
    }

    public function test_terminal_tip_not_matching_reported_tip_is_not_booked(): void
    {
        Setting::putValue(Setting::TERMINAL_TIPS_ENABLED, true);

        $component = $this->checkout()->call('startRemainingCardPayment');
        $cardPayment = CardPayment::sole();

        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id, terminalTipCents: 200);
        $this->sumUp->transactions[$cardPayment->sumup_client_transaction_id]['tip_amount'] = 1.0;

        $component->call('pollCardPayment')->assertHasErrors('payment');

        $this->assertSame(0, Payment::count());
    }

    public function test_tips_appear_in_reports_and_cash_count_but_not_in_revenue(): void
    {
        $this->actingAs($user = User::factory()->create(['role' => User::ROLE_ADMIN]));

        $component = $this->checkout()->call('setTipTotal', 15)->call('startRemainingCardPayment');
        $cardPayment = CardPayment::sole();
        $this->sumUp->payAtReader($cardPayment->sumup_client_transaction_id);
        $component->call('pollCardPayment');

        $report = app(DailySummaryReport::class)->build(today());

        $this->assertEquals(13.5, (float) $report['summary']['paid_amount']);
        $this->assertEquals(1.5, (float) $report['summary']['tip_amount']);
        $this->assertCount(1, $report['tips']);
        $this->assertEquals(1.5, $report['tips'][0]['amount']);

        $holder = app(CashCountService::class)->holder(app(CashCountService::class)->key(null, $user->id), today());
        $this->assertEquals(1.5, $holder['card_tips']);

        $closing = app(DailyClosingService::class)->close(today(), $user->id);

        $this->assertEquals(1.5, (float) $closing->snapshot['summary']['tip_amount']);
        $this->assertEquals(1.5, (float) $closing->snapshot['payments'][0]['tip_amount']);

        $this->get(route('admin.daily-closings.show', $closing))
            ->assertOk()
            ->assertSee('Trinkgeld (Karte)');
    }

    public function test_settings_validate_terminal_tip_rates(): void
    {
        $this->assertSame([5, 10, 15], Setting::parseTipRates('15, 5 10'));
        $this->assertNull(Setting::parseTipRates('5,10'));
        $this->assertNull(Setting::parseTipRates('5,5,10'));
        $this->assertNull(Setting::parseTipRates('0,10,20'));
        $this->assertNull(Setting::parseTipRates('5,10,abc'));

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(Settings::class)
            ->set('terminalTipRates', '5,10')
            ->call('save')
            ->assertHasErrors('terminalTipRates');

        Livewire::test(Settings::class)
            ->set('terminalTipsEnabled', true)
            ->set('terminalTipRates', '10, 15, 20')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::terminalTipsEnabled());
        $this->assertSame([10, 15, 20], Setting::terminalTipRates());
    }
}
