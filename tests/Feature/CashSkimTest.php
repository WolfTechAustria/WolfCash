<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\CashCounts\Index as CashCounts;
use App\Livewire\Admin\Settings\Index as Settings;
use App\Livewire\Floor\CashSkimReminder;
use App\Livewire\Pos\Checkout;
use App\Models\CashCount;
use App\Models\CashSkim;
use App\Models\Club;
use App\Models\Device;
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
use App\Services\WaiterReport;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Abschöpfen: Hinweis an der Kasse ab einem Bargeldlimit und Buchung im
 * Kassensturz.
 */
class CashSkimTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;

    private Table $table;

    private User $staff;

    private CashCountService $service;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-07-10 18:00:00');

        $this->table = Table::create(['number' => '7']);
        $this->device = Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'Kellner Anna',
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
        ]);
        $this->staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $this->service = app(CashCountService::class);
        $this->key = $this->service->key($this->device->id, null);

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);
        Setting::putValue(Setting::CASH_SKIM_LIMIT, 1000);
    }

    private function sale(float $amount, string $method = Payment::CASH): void
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_PAID]);

        Payment::create([
            'order_id' => $order->id,
            'amount' => $amount,
            'payment_method' => $method,
            'device_id' => $this->device->id,
        ]);
    }

    private function reminder()
    {
        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device->fingerprint])
            ->test(CashSkimReminder::class);
    }

    public function test_reminder_appears_at_limit_including_float_but_not_card(): void
    {
        $this->service->issueFloat($this->key, today(), 100, $this->staff);
        $this->sale(899.99);
        $this->sale(500, Payment::CARD);
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');

        $this->sale(0.01);
        $this->reminder()->assertSee('Bitte Bargeld abschöpfen')->assertSee('1.000,00');
    }

    public function test_no_reminder_without_limit_or_feature_or_in_training(): void
    {
        $this->sale(2000);

        Setting::putValue(Setting::CASH_SKIM_LIMIT, 0);
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');

        Setting::putValue(Setting::CASH_SKIM_LIMIT, 1000);
        Setting::putValue(Features::settingKey(Features::CASH_COUNTS), false);
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');

        Setting::putValue(Features::settingKey(Features::CASH_COUNTS), true);
        $this->device->forceFill(['training_mode' => true])->save();
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');
    }

    public function test_later_pauses_the_reminder_for_fifteen_minutes(): void
    {
        $this->sale(1200);

        $this->reminder()->call('later')->assertDontSee('Bitte Bargeld abschöpfen');

        $this->travel(14)->minutes();
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');

        $this->travel(2)->minutes();
        $this->reminder()->assertSee('Bitte Bargeld abschöpfen');
    }

    public function test_cash_payment_at_checkout_triggers_the_check(): void
    {
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar']);
        $product = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $category->id]);
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'price' => 5, 'status' => OrderItem::STATUS_PENDING, 'device_id' => $this->device->id]);
        $order->recalculateTotal();

        Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device->fingerprint])
            ->test(Checkout::class, ['table' => $this->table->fresh()])
            ->call('payOpen', 'cash')
            ->assertDispatched('cash-payment-booked');
    }

    public function test_reminder_is_part_of_the_pos_page(): void
    {
        $this->sale(1200);

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $this->device->fingerprint)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Bitte Bargeld abschöpfen');
    }

    public function test_staff_books_skim_with_suggestion_and_expected_drops(): void
    {
        $this->service->issueFloat($this->key, today(), 100, $this->staff);
        $this->sale(1047.50);
        $this->reminder()->call('later');

        $this->actingAs($this->staff);

        Livewire::test(CashCounts::class)
            ->assertSee('Abschöpfen fällig')
            ->call('openSkim', $this->key)
            ->assertSet('skimAmount', '1040,00')
            ->call('saveSkim')
            ->assertHasNoErrors()
            ->assertSet('skimKey', null)
            ->assertDontSee('Abschöpfen fällig');

        $holder = $this->service->holder($this->key, today());
        $this->assertSame(1040.0, $holder['skimmed']);
        $this->assertSame(107.5, $holder['expected']);
        $this->assertSame($this->staff->id, CashSkim::query()->sole()->created_by);
        $this->assertDatabaseHas('activity_logs', ['event' => 'cash_count.skimmed']);

        // Limit wieder erreicht: trotz „Später erinnern“ sofort neu hinweisen
        $this->sale(900);
        auth()->logout();
        $this->reminder()->assertSee('Bitte Bargeld abschöpfen');
    }

    public function test_skim_must_be_positive_and_not_exceed_expected(): void
    {
        $this->sale(50);
        $this->actingAs($this->staff);

        foreach (['0', '-5', '50,01', 'abc', ''] as $amount) {
            Livewire::test(CashCounts::class)
                ->call('openSkim', $this->key)
                ->set('skimAmount', $amount)
                ->call('saveSkim')
                ->assertHasErrors('skimAmount');
        }

        $this->assertSame(0, CashSkim::query()->count());
    }

    public function test_skim_can_be_taken_back_until_counted(): void
    {
        $this->sale(500);
        $wrong = $this->service->skim($this->key, today(), 400, $this->staff);
        $this->actingAs($this->staff);

        Livewire::test(CashCounts::class)->call('openSkim', $this->key)->call('cancelSkim', $wrong->id)->assertHasNoErrors();
        $this->assertSame(500.0, $this->service->holder($this->key, today())['expected']);

        $skim = $this->service->skim($this->key, today(), 300, $this->staff);
        $count = $this->service->count($this->key, today(), [20000 => 1], null, $this->staff);
        $this->assertSame(0.0, (float) $count->difference);

        $this->expectException(RuntimeException::class);
        $this->service->cancelSkim($skim);
    }

    public function test_club_user_cannot_touch_other_clubs_skims(): void
    {
        $other = Club::create(['name' => 'Musikverein']);
        $this->sale(500);
        $skim = $this->service->skim($this->key, today(), 100, $this->staff);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF, 'club_id' => $other->id]));

        Livewire::test(CashCounts::class)->call('openSkim', $this->key)->assertNotFound();
        Livewire::test(CashCounts::class)->call('cancelSkim', $skim->id)->assertNotFound();
        $this->assertSame(1, CashSkim::query()->count());
    }

    public function test_reports_closing_and_protocol_include_skims(): void
    {
        $this->service->issueFloat($this->key, today(), 100, $this->staff);
        $this->sale(600);
        $this->service->skim($this->key, today(), 500, $this->staff);

        $row = app(WaiterReport::class)->build(today(), today())['rows']->sole();
        $this->assertSame(500.0, $row['skimmed']);
        $this->assertSame(200.0, $row['cash_due']);

        $this->service->count($this->key, today(), [20000 => 1], null, $this->staff);
        $count = CashCount::query()->with('skims.createdByUser')->sole();
        $this->assertSame(200.0, (float) $count->expected_amount);
        $this->assertStringContainsString(
            'Abgeschöpft 18:00 Uhr',
            view('admin.cash-counts.pdf', ['count' => $count, 'generatedAt' => now()])->render()
        );

        // Nach der Zählung beginnt ein neuer Zeitraum ohne Abschöpfungen
        $this->assertSame(0.0, $this->service->holder($this->key, today())['skimmed']);

        $closing = app(DailyClosingService::class)->close(today());
        $this->assertEqualsWithDelta(500, $closing->snapshot['cash_counts'][0]['skimmed_amount'], 0.001);

        $this->expectException(RuntimeException::class);
        $this->service->skim($this->key, today(), 10, $this->staff);
    }

    public function test_uncounted_cash_from_the_evening_still_counts_after_midnight(): void
    {
        $this->sale(800);

        Carbon::setTestNow('2026-07-11 01:00:00');
        $this->sale(250);
        $this->reminder()->assertSee('1.050,00');

        Carbon::setTestNow('2026-07-11 06:00:00');
        $this->reminder()->assertDontSee('Bitte Bargeld abschöpfen');
    }

    public function test_limit_is_saved_in_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(Settings::class)
            ->assertSet('cashSkimLimit', '1000')
            ->set('cashSkimLimit', '750')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(750, Setting::cashSkimLimit());

        Livewire::test(Settings::class)->set('cashSkimLimit', '-1')->call('save')->assertHasErrors('cashSkimLimit');

        Livewire::test(Settings::class)->set('cashSkimLimit', '')->call('save')->assertHasNoErrors();
        $this->assertSame(0, Setting::cashSkimLimit());
    }
}
