<?php

namespace Tests\Feature;

use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Admin\ProductCategories\Index as Categories;
use App\Models\Club;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\PrintOutput;
use App\Models\Printer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Printing\PrintOutputRenderer;
use App\Services\DailyClosingService;
use App\Services\DailySummaryReport;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Support\TaxBreakdown;
use App\Support\TaxRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Steuersätze je Kategorie/Produkt, Snapshot in der Bestellung,
 * Ausweis auf Beleg und in Berichten (RKSV Phase A).
 */
class TaxRatesTest extends TestCase
{
    use RefreshDatabase;

    private Table $table;

    private ProductCategory $drinks;

    private ProductCategory $food;

    private Product $beer;

    private Product $schnitzel;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Alles']);
        $this->drinks = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke', 'tax_rate' => 20]);
        $this->food = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Speisen', 'tax_rate' => 10]);

        $this->beer = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $this->drinks->id]);
        $this->schnitzel = Product::create(['name' => 'Schnitzel', 'price' => 11, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $this->food->id]);
    }

    private function order(): Order
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->beer->id, 'quantity' => 2, 'price' => 5]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->schnitzel->id, 'quantity' => 1, 'price' => 11]);

        return $order;
    }

    private function renderReceipt(): array
    {
        $job = PrintJob::query()->where('type', PrintJob::TYPE_RECEIPT)->latest('id')->firstOrFail();
        $printer = Printer::create(['name' => 'Kassa', 'is_active' => true]);

        $output = PrintOutput::create([
            'print_job_id' => $job->id,
            'printer_id' => $printer->id,
            'quantity' => 1,
            'type' => PrintOutput::TYPE_RECEIPT,
            'status' => 'pending',
            'payload' => $job->payload,
        ]);

        return array_map('strval', app(PrintOutputRenderer::class)->render($output)->lines);
    }

    private function vatClub(): void
    {
        Club::default()->update(['vat_liable' => true, 'vat_id' => 'ATU12345678', 'address' => "Hauptplatz 1\n1234 Musterdorf"]);
        Club::flush();
    }

    public function test_rate_comes_from_product_then_category_then_twenty_percent(): void
    {
        $this->assertSame(20.0, TaxRate::forProduct($this->beer));
        $this->assertSame(10.0, TaxRate::forProduct($this->schnitzel));

        $this->schnitzel->update(['tax_rate' => 13]);
        $this->assertSame(13.0, TaxRate::forProduct($this->schnitzel->fresh()));

        $this->drinks->update(['tax_rate' => null]);
        $this->assertSame(20.0, TaxRate::forProduct($this->beer->fresh()));
        $this->assertSame('C', TaxRate::letter(13));
    }

    public function test_order_item_keeps_rate_snapshot_and_split_copies_it(): void
    {
        $order = $this->order();
        $food = OrderItem::query()->where('product_id', $this->schnitzel->id)->sole();
        $this->assertEquals(10, (float) $food->tax_rate);

        // spätere Änderung der Kategorie ändert die Bestellung nicht
        $this->food->update(['tax_rate' => 20]);
        $beer = OrderItem::query()->where('product_id', $this->beer->id)->sole();

        app(PaymentService::class)->paySelection($order, [$beer->id => 1], 'cash');

        $this->assertEquals(10, (float) $food->fresh()->tax_rate);
        $this->assertSame([20.0, 20.0], OrderItem::query()->where('product_id', $this->beer->id)->pluck('tax_rate')->map(fn ($r) => (float) $r)->all());
    }

    public function test_cart_rate_from_self_order_is_kept(): void
    {
        $order = app(OrderService::class)->createOrder($this->table->id, [
            ['id' => $this->beer->id, 'quantity' => 1, 'price' => 5, 'tax_rate' => 13.0],
            ['id' => $this->schnitzel->id, 'quantity' => 1, 'price' => 11],
        ]);

        $this->assertEquals([13.0, 10.0], $order->items()->orderBy('id')->pluck('tax_rate')->map(fn ($r) => (float) $r)->all());
    }

    public function test_breakdown_sums_gross_per_rate_before_rounding(): void
    {
        $rows = TaxBreakdown::fromLines([
            ['gross' => 5.5, 'rate' => 10],
            ['gross' => 10, 'rate' => 20],
            ['gross' => 4.5, 'rate' => 10],
            ['gross' => 2, 'rate' => null],
        ]);

        $this->assertSame([
            ['rate' => 20.0, 'letter' => 'A', 'gross' => 12.0, 'net' => 10.0, 'tax' => 2.0],
            ['rate' => 10.0, 'letter' => 'B', 'gross' => 10.0, 'net' => 9.09, 'tax' => 0.91],
        ], $rows);

        $this->assertSame(['gross' => 22.0, 'net' => 19.09, 'tax' => 2.91], TaxBreakdown::totals($rows));
    }

    public function test_receipt_shows_vat_only_for_vat_liable_club(): void
    {
        app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $lines = $this->renderReceipt();
        $this->assertNotContains('UID: ATU12345678', $lines);
        $this->assertEmpty(array_filter($lines, fn ($l) => str_contains($l, 'Netto')));

        $this->vatClub();
        app(PaymentService::class)->payRemaining($this->order(), 'card');

        $lines = $this->renderReceipt();
        $this->assertContains('Hauptplatz 1', $lines);
        $this->assertContains('UID: ATU12345678', $lines);
        $this->assertContains('  Summe: 10,00 EUR A', $lines);
        $this->assertContains('  Summe: 11,00 EUR B', $lines);
        $this->assertContains(sprintf('%-6s%9s%8s%9s', 'A 20%', '8,33', '1,67', '10,00'), $lines);
        $this->assertContains(sprintf('%-6s%9s%8s%9s', 'B 10%', '10,00', '1,00', '11,00'), $lines);
    }

    public function test_reports_show_revenue_per_rate_for_vat_liable_clubs(): void
    {
        app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $this->assertSame([], app(DailySummaryReport::class)->build(today())['taxes']);

        $this->vatClub();
        $taxes = app(DailySummaryReport::class)->build(today())['taxes'];

        $this->assertCount(2, $taxes);
        $this->assertEquals(['A', 10.0, 8.33, 1.67], [$taxes[0]['letter'], $taxes[0]['gross'], $taxes[0]['net'], $taxes[0]['tax']]);
        $this->assertEquals(['B', 11.0], [$taxes[1]['letter'], $taxes[1]['gross']]);

        $closing = app(DailyClosingService::class)->close(today());
        $this->assertCount(2, $closing->snapshot['taxes']);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('admin.daily-closings.show', $closing))
            ->assertOk()
            ->assertSee('Umsatz je Steuersatz');
    }

    public function test_category_requires_rate_and_dashboard_warns_about_missing_rates(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        Livewire::test(Categories::class)
            ->set('name', 'Süßes')
            ->set('product_group_id', $this->drinks->product_group_id)
            ->call('save')
            ->assertHasErrors(['tax_rate' => 'required'])
            ->set('tax_rate', '13')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(13, (float) ProductCategory::where('name', 'Süßes')->value('tax_rate'));

        Livewire::test(Dashboard::class)->assertDontSee('Steuersätze fehlen');

        $this->drinks->update(['tax_rate' => null]);

        Livewire::test(Dashboard::class)->assertSee('Steuersätze fehlen')->assertSee('1 Kategorie');
    }
}
