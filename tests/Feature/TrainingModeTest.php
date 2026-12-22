<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\Training\Index as TrainingPage;
use App\Livewire\Pos\Checkout;
use App\Livewire\Pos\Index as PosIndex;
use App\Models\ActivityLog;
use App\Models\CashRegister;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\RksvReceipt;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Printing\ProductionTicketRenderer;
use App\Services\DailyClosingService;
use App\Services\DailySummaryReport;
use App\Services\PaymentService;
use App\Services\Rksv\RksvService;
use App\Support\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Trainingsmodus je Gerät: getrennte Buchungen, die nirgends zählen.
 */
class TrainingModeTest extends TestCase
{
    use RefreshDatabase;

    private Product $beer;

    private Device $trainee;

    private Device $waiter;

    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $group = ProductGroup::create(['name' => 'Getränke']);
        $bar = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar', 'tax_rate' => 20]);

        $this->beer = Product::create([
            'name' => 'Bier', 'price' => 5, 'available_quantity' => 10, 'is_active' => true,
            'product_category_id' => $bar->id,
        ]);

        $this->table = Table::create(['number' => '7']);
        $this->trainee = $this->device('Schulung', training: true);
        $this->waiter = $this->device('Kellner Anna');
    }

    private function device(string $name, bool $training = false): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => $name,
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
            'training_mode' => $training,
        ]);
    }

    private function book(Device $device, int $quantity = 2): void
    {
        $pos = Livewire::withCookies([EnsureFloorDevice::COOKIE => $device->fingerprint])
            ->test(PosIndex::class)
            ->call('selectTable', $this->table->id);

        for ($i = 0; $i < $quantity; $i++) {
            $pos->call('addProduct', $this->beer->id);
        }

        $pos->call('bonieren');
    }

    private function checkout(Device $device)
    {
        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $device->fingerprint])
            ->test(Checkout::class, ['table' => $this->table->fresh()]);
    }

    public function test_training_device_books_separately_and_nothing_counts(): void
    {
        $this->book($this->trainee, 3);
        $this->book($this->waiter, 2);

        $training = Order::withoutGlobalScopes()->where('is_training', true)->sole();
        $live = Order::withoutGlobalScopes()->where('is_training', false)->sole();
        $this->assertSame($this->table->id, $training->table_id);
        $this->assertTrue($training->items->every(fn (OrderItem $item) => $item->is_training));

        // Jede Kasse sieht nur die Bestellung ihres Modus
        $this->checkout($this->trainee)->assertSet('order.id', $training->id)->call('payOpen', 'cash');
        $this->checkout($this->waiter)->assertSet('order.id', $live->id)->call('payOpen', 'cash');

        $this->assertTrue(Payment::query()->where('order_id', $training->id)->sole()->is_training);

        // Bestand: nur die echte Bestellung zählt
        $this->assertSame(8, (int) $this->beer->fresh()->available_quantity);

        Training::set(null);
        $report = app(DailySummaryReport::class)->build(today());
        $this->assertEqualsWithDelta(10.0, $report['summary']['paid_amount'], 0.001);

        $closing = app(DailyClosingService::class)->close(today());
        $this->assertEqualsWithDelta(10.0, (float) $closing->paid_amount, 0.001);

        // Trainingsdaten sind mit dem Abschluss gelöscht
        $this->assertSame(0, Order::withoutGlobalScopes()->where('is_training', true)->count());
        $this->assertSame(0, Payment::query()->where('is_training', true)->count());
        $this->assertSame(1, Order::query()->count());
    }

    public function test_card_payment_is_blocked_in_training(): void
    {
        $this->book($this->trainee, 1);

        $this->checkout($this->trainee)->assertSet('cardPaymentEnabled', false);

        $order = Order::withoutGlobalScopes()->where('is_training', true)->sole();

        $this->expectException(\RuntimeException::class);
        app(PaymentService::class)->payRemaining($order, Payment::CARD);
    }

    public function test_training_bons_are_marked(): void
    {
        $this->book($this->trainee, 1);

        Training::set(null);
        $job = PrintJob::create([
            'order_id' => Order::query()->where('is_training', true)->sole()->id,
            'type' => PrintJob::TYPE_PRODUCTION,
            'status' => PrintJob::STATUS_PENDING,
            'payload' => ['items' => [['name' => 'Bier', 'quantity' => 1]]],
        ]);
        $document = app(ProductionTicketRenderer::class)->render($job)[0];
        $lines = array_map('strval', $document->lines);

        $this->assertSame('Testbon', $document->title);

        $this->assertSame('*** TRAINING ***', $lines[0]);
        $this->assertContains('NICHT ZUBEREITEN', $lines);
    }

    public function test_rksv_training_receipt_keeps_turnover(): void
    {
        $rksv = app(RksvService::class);
        $register = $rksv->create(null, 'KASSE-1', CashRegister::ENV_TEST, 'u123', 'geheim');
        $rksv->start($register);

        $this->book($this->trainee, 2);
        $this->checkout($this->trainee)->call('payOpen', 'cash');

        $receipt = RksvReceipt::query()->where('type', RksvReceipt::TYPE_TRAINING)->sole();
        $fields = explode('_', $receipt->payloadText());

        $this->assertSame('10,00', $fields[5]);
        $this->assertSame(base64_encode('TRA'), $fields[10]);
        $this->assertSame(0, $register->refresh()->turnover_cents);
        $this->assertSame('Trainingsbeleg', $receipt->label());
    }

    public function test_staff_switches_training_mode_and_deletes_training_data(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $this->book($this->trainee, 1);
        Training::set(null);

        Livewire::actingAs($staff)->test(TrainingPage::class)
            ->assertSee('Kellner Anna')
            ->call('toggle', $this->waiter->id)
            ->call('toggle', $this->trainee->id)
            ->call('purge')
            ->assertSee('1 Trainingsbestellungen gelöscht.');

        $this->assertTrue($this->waiter->fresh()->training_mode);
        $this->assertFalse($this->trainee->fresh()->training_mode);
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->assertSame(3, ActivityLog::query()->where('event', ActivityLog::TRAINING_CHANGED)->count());

        $this->actingAs($staff)->get(route('admin.training'))->assertOk()->assertSee('Trainingsmodus');
    }
}
