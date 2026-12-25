<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\WaiterReports\Index as WaiterReportPage;
use App\Models\Club;
use App\Models\Device;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\CashCountService;
use App\Services\DailySummaryReport;
use App\Services\WaiterReport;
use App\Services\WaiterReportExcel;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kellner-Endauswertung mit Excel-Export.
 */
class WaiterReportTest extends TestCase
{
    use RefreshDatabase;

    private Product $beer;

    private Product $cup;

    private Device $anna;

    private Device $bernd;

    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow('2026-07-10 18:00:00');

        $group = ProductGroup::create(['name' => 'Getränke']);
        $bar = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar']);

        $this->beer = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $bar->id]);
        $this->cup = Product::create(['name' => 'Becher', 'price' => 2, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $bar->id, 'is_deposit' => true]);

        $this->table = Table::create(['number' => '7']);
        $this->anna = $this->device('Anna');
        $this->bernd = $this->device('Bernd');
    }

    private function device(string $name, ?int $clubId = null): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => $name,
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
            'club_id' => $clubId,
        ]);
    }

    private function sale(Device $booker, Device $collector, int $quantity, string $method = Payment::CASH, int $cups = 0, float $tip = 0, bool $training = false): Order
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_PAID]);
        $order->forceFill(['is_training' => $training])->save();

        $payment = Payment::create([
            'order_id' => $order->id,
            'amount' => $quantity * 5 + $cups * 2,
            'tip_amount' => $tip,
            'payment_method' => $method,
            'device_id' => $collector->id,
            'club_id' => $collector->club_id,
        ]);

        foreach ([[$this->beer, $quantity], [$this->cup, $cups]] as [$product, $count]) {
            if ($count > 0) {
                OrderItem::create([
                    'order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $count, 'price' => $product->price,
                    'device_id' => $booker->id, 'payment_id' => $payment->id, 'paid_at' => now(),
                ]);
            }
        }

        return $order;
    }

    private function report(?Club $club = null): array
    {
        return app(WaiterReport::class)->build(today(), today(), $club);
    }

    public function test_figures_per_waiter_match_daily_summary(): void
    {
        $this->sale($this->anna, $this->anna, 4, cups: 3);
        $this->sale($this->anna, $this->bernd, 2, Payment::CARD, tip: 1.5);
        $this->sale($this->bernd, $this->bernd, 1, Payment::VOUCHER);
        $this->sale($this->anna, $this->anna, 50, training: true);

        $report = $this->report();
        $rows = $report['rows']->keyBy('name');

        $this->assertSame(['Anna', 'Bernd'], $rows->keys()->all());
        $this->assertSame(30.0, $rows['Anna']['booked']);
        $this->assertSame(20.0, $rows['Anna']['paid']);
        $this->assertSame(26.0, $rows['Anna']['cash']);
        $this->assertSame(6.0, $rows['Anna']['deposit']);
        $this->assertSame([['group' => 'Getränke', 'category' => 'Bar', 'name' => 'Bier', 'quantity' => 6, 'amount' => 30.0]], $rows['Anna']['products']);

        // Eingelöster Bon ist kein Umsatz
        $this->assertSame(0.0, $rows['Bernd']['booked']);
        $this->assertSame(10.0, $rows['Bernd']['paid']);
        $this->assertSame(5.0, $rows['Bernd']['voucher']);
        $this->assertSame(1.5, $rows['Bernd']['tips']);

        $daily = app(DailySummaryReport::class)->build(today());

        foreach ($daily['devices'] as $device) {
            $this->assertEqualsWithDelta($device['booked_amount'], $rows[$device['name']]['booked'], 0.001);
            $this->assertEqualsWithDelta($device['paid_amount'], $rows[$device['name']]['paid'], 0.001);
        }

        $this->assertEqualsWithDelta($daily['summary']['paid_amount'], $report['totals']['paid'], 0.001);
    }

    public function test_cancellation_counts_for_booking_waiter(): void
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);
        $item = OrderItem::create(['order_id' => $order->id, 'product_id' => $this->beer->id, 'quantity' => 3, 'price' => 5, 'device_id' => $this->anna->id]);
        $item->update(['cancelled_quantity' => 1]);
        OrderItemCancellation::create(['order_item_id' => $item->id, 'quantity' => 1, 'reason' => 'Falsch', 'cancelled_at' => now()]);

        $row = $this->report()['rows']->sole();

        $this->assertSame(10.0, $row['booked']);
        $this->assertSame(5.0, $row['cancelled']);
        $this->assertSame('none', $row['count_status']);
    }

    public function test_cash_counts_over_several_days(): void
    {
        $cash = app(CashCountService::class);
        $key = 'd'.$this->anna->id;

        $cash->issueFloat($key, today(), 100, null);
        $this->sale($this->anna, $this->anna, 4);
        $this->assertSame('open', $this->report()['rows']->sole()['count_status']);

        Carbon::setTestNow(now()->addHour());
        $cash->count($key, today(), [10000 => 1, 1000 => 1, 500 => 1], null, null);

        $row = $this->report()['rows']->sole();
        $this->assertSame('counted', $row['count_status']);
        $this->assertSame(120.0, $row['cash_due']);
        $this->assertSame(-5.0, $row['difference']);

        // Am nächsten Tag bar kassiert, noch nicht gezählt
        Carbon::setTestNow(now()->addDay());
        $this->sale($this->anna, $this->anna, 1);

        $row = app(WaiterReport::class)->build(today()->subDay(), today())['rows']->sole();
        $this->assertSame('open', $row['count_status']);
        $this->assertSame(125.0, $row['cash_due']);

        Setting::putValue(Features::settingKey(Features::CASH_COUNTS), false);
        $this->assertFalse($this->report()['show_cash_counts']);
    }

    public function test_page_filters_event_and_restricts_club_users(): void
    {
        $club = Club::create(['name' => 'Musikverein', 'is_active' => true]);
        $music = $this->device('Musik-Handy', $club->id);

        $this->sale($this->anna, $this->anna, 2);
        $this->sale($music, $music, 1);

        Carbon::setTestNow(now()->addDay());
        $event = Event::create(['name' => 'Zeltfest', 'starts_on' => today()->subDay(), 'ends_on' => today()]);

        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);

        Livewire::actingAs($staff)->test(WaiterReportPage::class)
            ->assertSee('Keine Buchungen in diesem Zeitraum.')
            ->set('period', 'event-'.$event->id)
            ->assertSee('Anna')
            ->assertSee('Musik-Handy')
            ->call('toggle', 'd'.$this->anna->id)
            ->assertSee('Bonierte Artikel')
            ->call('exportExcel')
            ->assertFileDownloaded('kellner-endauswertung-2026-07-10_2026-07-11.xlsx');

        $clubUser = User::factory()->create(['role' => User::ROLE_STAFF, 'club_id' => $club->id]);

        Livewire::actingAs($clubUser)->test(WaiterReportPage::class)
            ->set('club', '')
            ->set('period', 'yesterday')
            ->assertSee('Musik-Handy')
            ->assertDontSee('Anna');

        $this->actingAs($staff)->get(route('admin.waiter-reports'))->assertOk();
    }

    public function test_excel_file_is_readable_and_text_is_no_formula(): void
    {
        $this->anna->update(['name' => '=1+1 & <Anna>']);
        $this->sale($this->anna, $this->anna, 4, cups: 1);
        app(CashCountService::class)->issueFloat('d'.$this->anna->id, today(), 50, null);

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, app(WaiterReportExcel::class)->render(today(), today()));

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file, \ZipArchive::CHECKCONS));

        $names = [];
        foreach (simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet as $sheet) {
            $names[] = (string) $sheet['name'];
        }
        $this->assertSame(['Kellner', 'Artikel', 'Zahlungen', 'Stornos', 'Kassensturz'], $names);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromIndex($i)), $zip->getNameIndex($i));
        }

        $rows = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'))->sheetData->row;
        $this->assertSame('=1+1 & <Anna>', (string) $rows[1]->c[0]->is->t);
        $this->assertSame('inlineStr', (string) $rows[1]->c[0]['t']);
        $this->assertSame('20.00', (string) $rows[1]->c[1]->v);
        $this->assertSame('Summe', (string) $rows[2]->c[0]->is->t);

        // 10.07.2026 18:00 Ortszeit als Excel-Datum
        $paid = simplexml_load_string($zip->getFromName('xl/worksheets/sheet3.xml'))->sheetData->row[1];
        $this->assertSame('46213.75000000', (string) $paid->c[0]->v);

        $zip->close();
        unlink($file);
    }
}
