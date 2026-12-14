<?php

namespace Tests\Feature;

use App\Events\ProductionBoardChanged;
use App\Jobs\ProcessPrintJob;
use App\Livewire\Production\Index as ProductionIndex;
use App\Models\ActivityLog;
use App\Models\CloudPrintDocument;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\PrintOutput;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Models\Table;
use App\Services\OrderCancellationService;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionMonitorTest extends TestCase
{
    use RefreshDatabase;

    private Table $table;

    private ProductionStation $station;

    protected function setUp(): void
    {
        parent::setUp();

        config(['printing.driver' => 'simulation']);

        $this->table = Table::create(['number' => '7', 'name' => 'Tisch 7']);
        $this->station = ProductionStation::create(['name' => 'Küche']);
    }

    private function product(string $name, ?string $trigger, string $printMode = Product::PRINT_GROUPED): Product
    {
        $printer = $trigger === null
            ? null
            : Printer::create(['name' => $name.' Drucker', 'is_active' => true, 'print_trigger' => $trigger]);

        $category = ProductCategory::create([
            'product_group_id' => ProductGroup::firstOrCreate(['name' => 'Speisen'])->id,
            'printer_id' => $printer?->id,
            'production_station_id' => $this->station->id,
            'name' => $name,
        ]);

        return Product::create([
            'name' => $name,
            'price' => 10,
            'available_quantity' => -1,
            'is_active' => true,
            'print_mode' => $printMode,
            'product_category_id' => $category->id,
        ]);
    }

    private function book(Product $product, int $quantity = 1): Order
    {
        return app(OrderService::class)->createOrder(
            $this->table->id,
            [['id' => $product->id, 'quantity' => $quantity, 'price' => 10]],
            app(PrintService::class),
        );
    }

    private function job(): PrintJob
    {
        return PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->latest('id')->firstOrFail();
    }

    private function itemId(PrintJob $job): int
    {
        return (int) $job->payload['items'][0]['order_item_id'];
    }

    public function test_immediately_printed_bons_are_not_shown(): void
    {
        $this->book($this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE));

        $this->assertFalse($this->job()->show_on_monitor);

        Livewire::test(ProductionIndex::class)
            ->assertDontSee('Pizza')
            ->assertSee('Keine offenen Bons');
    }

    public function test_delayed_bons_are_shown(): void
    {
        $this->book($this->product('Gulasch', Printer::PRINT_TRIGGER_ON_JOB_COMPLETE));

        Livewire::test(ProductionIndex::class)->assertSee('Gulasch');
    }

    public function test_bons_without_printer_are_shown_and_not_sent_to_print(): void
    {
        $this->book($this->product('Salat', null));

        $job = $this->job();

        $this->assertTrue($job->show_on_monitor);
        $this->assertFalse($job->ready_to_print);
        $this->assertNotSame(PrintJob::STATUS_FAILED, $job->status);

        Livewire::test(ProductionIndex::class)->assertSee('Salat');
    }

    public function test_mixed_printers_in_one_station_get_separate_bons(): void
    {
        $pizza = $this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE);
        $salat = $this->product('Salat', null);

        app(OrderService::class)->createOrder(
            $this->table->id,
            [
                ['id' => $pizza->id, 'quantity' => 1, 'price' => 10],
                ['id' => $salat->id, 'quantity' => 1, 'price' => 10],
            ],
            app(PrintService::class),
        );

        $jobs = PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->get();

        $this->assertCount(2, $jobs);

        $pizzaJob = $jobs->firstWhere('printer_id', $pizza->category->printer_id);
        $salatJob = $jobs->firstWhere('printer_id', null);

        $this->assertFalse($pizzaJob->show_on_monitor);
        $this->assertTrue($pizzaJob->ready_to_print);
        $this->assertTrue($salatJob->show_on_monitor);
        $this->assertFalse($salatJob->ready_to_print);

        Livewire::test(ProductionIndex::class)
            ->assertSee('Salat')
            ->assertDontSee('Pizza');
    }

    public function test_bons_for_deactivated_immediate_printer_are_shown(): void
    {
        $pizza = $this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE);
        $pizza->category->printer->update(['is_active' => false]);

        $this->book($pizza);

        $job = $this->job();

        $this->assertTrue($job->show_on_monitor);
        $this->assertFalse($job->ready_to_print);

        Livewire::test(ProductionIndex::class)->assertSee('Pizza');
    }

    private function failedImmediateJob(): PrintJob
    {
        $this->book($this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE));

        $job = $this->job();
        $job->update(['status' => PrintJob::STATUS_FAILED, 'error_message' => 'Drucker nicht erreichbar']);

        return $job;
    }

    public function test_failed_immediate_print_is_reported_on_monitor(): void
    {
        $this->failedImmediateJob();

        Livewire::test(ProductionIndex::class)
            ->assertSee('1 Bon wurde nicht gedruckt')
            ->assertSee('Drucker nicht erreichbar')
            ->assertSee('1x Pizza')
            ->assertSee('Keine offenen Bons');
    }

    public function test_failed_print_broadcasts_to_monitors(): void
    {
        $this->book($this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE));
        $job = $this->job();

        Event::fake([ProductionBoardChanged::class]);

        $job->update(['status' => PrintJob::STATUS_FAILED]);

        Event::assertDispatched(ProductionBoardChanged::class);
    }

    public function test_old_failed_prints_are_not_reported(): void
    {
        $job = $this->failedImmediateJob();
        $job->forceFill(['created_at' => now()->subHours(PrintJob::MONITOR_ALERT_HOURS + 1)])->save();

        Livewire::test(ProductionIndex::class)->assertDontSee('nicht gedruckt');
    }

    public function test_failed_print_can_be_taken_over_by_monitor(): void
    {
        $job = $this->failedImmediateJob();

        Livewire::test(ProductionIndex::class)
            ->call('takeOverFailedPrint', $job->id)
            ->assertDontSee('nicht gedruckt')
            ->assertSee('Druck fehlgeschlagen')
            ->assertSee('Pizza');

        $job->refresh();
        $this->assertTrue($job->show_on_monitor);
        $this->assertFalse($job->ready_to_print);

        Livewire::test(ProductionIndex::class)->call('completeJob', $job->id);

        $this->assertNotNull($job->fresh()->production_completed_at);
        $this->assertSame(PrintJob::STATUS_FAILED, $job->fresh()->status);
    }

    public function test_failed_print_can_be_retried(): void
    {
        $job = $this->failedImmediateJob();

        Queue::fake();

        Livewire::test(ProductionIndex::class)
            ->call('retryFailedPrint', $job->id)
            ->assertDontSee('nicht gedruckt');

        $this->assertSame(PrintJob::STATUS_PENDING, $job->fresh()->status);
        Queue::assertPushed(ProcessPrintJob::class, fn (ProcessPrintJob $queued) => $queued->printJobId === $job->id);
    }

    public function test_offline_cloud_printer_with_waiting_bons_is_reported(): void
    {
        $printer = $this->product('Pizza', Printer::PRINT_TRIGGER_IMMEDIATE)->category->printer;
        $printer->update(['connection_type' => Printer::CONNECTION_CLOUDPRNT, 'name' => 'Pizza-Star']);

        CloudPrintDocument::create([
            'printer_id' => $printer->id,
            'payload' => [],
            'status' => CloudPrintDocument::STATUS_QUEUED,
        ]);

        Livewire::test(ProductionIndex::class)->assertSee('Pizza-Star ist offline');

        $printer->forceFill(['last_seen_at' => now()])->save();

        Livewire::test(ProductionIndex::class)->assertDontSee('ist offline');
    }

    private function logs(string $event): array
    {
        return ActivityLog::query()->where('event', $event)->orderBy('id')->pluck('description')->all();
    }

    public function test_item_changes_are_logged(): void
    {
        $this->book($this->product('Knödel', Printer::PRINT_TRIGGER_ON_ITEM_COMPLETE, Product::PRINT_SPLIT), 2);
        $job = $this->job();
        $itemId = $this->itemId($job);

        Livewire::test(ProductionIndex::class)
            ->call('completeItemUnit', $job->id, $itemId)
            ->call('reopenItemUnit', $job->id, $itemId)
            ->call('reopenItemUnit', $job->id, $itemId)
            ->call('completeGroupedItem', $job->id, $itemId);

        $this->assertSame(
            ["Tisch 7 · Bon #{$job->id}: Knödel fertig (1/2 fertig)", "Tisch 7 · Bon #{$job->id}: Knödel fertig (2/2 fertig)"],
            $this->logs(ActivityLog::PRODUCTION_ITEM_COMPLETED)
        );
        $this->assertSame(
            ["Tisch 7 · Bon #{$job->id}: Knödel zurückgesetzt (0/2 fertig)"],
            $this->logs(ActivityLog::PRODUCTION_ITEM_REOPENED)
        );
        $this->assertSame(
            ["Tisch 7 · Bon #{$job->id}: abgeschlossen"],
            $this->logs(ActivityLog::PRODUCTION_JOB_COMPLETED)
        );
    }

    public function test_forced_job_completion_logs_open_items(): void
    {
        $this->book($this->product('Gulasch', Printer::PRINT_TRIGGER_ON_JOB_COMPLETE), 3);
        $job = $this->job();

        Livewire::test(ProductionIndex::class)
            ->call('completeJob', $job->id)
            ->call('completeJob', $job->id);

        $this->assertSame(
            ["Tisch 7 · Bon #{$job->id}: komplett fertiggestellt (offen war: 3x Gulasch)"],
            $this->logs(ActivityLog::PRODUCTION_JOB_COMPLETED)
        );
    }

    public function test_failed_print_actions_are_logged(): void
    {
        $job = $this->failedImmediateJob();

        Queue::fake();

        Livewire::test(ProductionIndex::class)->call('retryFailedPrint', $job->id);
        $job->refresh()->update(['status' => PrintJob::STATUS_FAILED, 'error_message' => 'Papier leer']);
        Livewire::test(ProductionIndex::class)->call('takeOverFailedPrint', $job->id);

        $this->assertSame(
            ["Tisch 7 · Bon #{$job->id}: erneut an den Drucker gesendet"],
            $this->logs(ActivityLog::PRODUCTION_PRINT_RETRIED)
        );
        $this->assertDatabaseHas('activity_logs', [
            'event' => ActivityLog::PRODUCTION_PRINT_TAKEN_OVER,
            'subject_id' => $job->id,
            'properties->error' => 'Papier leer',
        ]);
    }

    public function test_receipts_are_not_shown(): void
    {
        PrintJob::create([
            'order_id' => Order::create(['table_id' => $this->table->id])->id,
            'type' => PrintJob::TYPE_RECEIPT,
            'status' => PrintJob::STATUS_PENDING,
            'ready_to_print' => true,
            'payload' => ['items' => []],
        ]);

        Livewire::test(ProductionIndex::class)->assertSee('Keine offenen Bons');
    }

    public function test_tapping_a_bon_completed_on_another_monitor_is_harmless(): void
    {
        $this->book($this->product('Gulasch', Printer::PRINT_TRIGGER_ON_JOB_COMPLETE));
        $job = $this->job();

        $otherMonitor = Livewire::test(ProductionIndex::class);

        Livewire::test(ProductionIndex::class)->call('completeJob', $job->id);

        $otherMonitor
            ->call('completeGroupedItem', $job->id, $this->itemId($job))
            ->assertOk()
            ->call('completeJob', $job->id)
            ->assertOk()
            ->assertDontSee('Gulasch');

        $this->assertNotNull($job->fresh()->production_completed_at);
    }

    public function test_foreign_item_is_ignored(): void
    {
        $this->book($this->product('Gulasch', Printer::PRINT_TRIGGER_ON_JOB_COMPLETE));
        $job = $this->job();

        Livewire::test(ProductionIndex::class)
            ->call('completeGroupedItem', $job->id, 999999)
            ->assertOk();

        $this->assertNull($job->fresh()->production_completed_at);
    }

    public function test_cancelled_quantity_is_shown_and_not_required(): void
    {
        $this->book($this->product('Knödel', Printer::PRINT_TRIGGER_ON_ITEM_COMPLETE, Product::PRINT_SPLIT), 3);
        $job = $this->job();
        $itemId = $this->itemId($job);

        app(OrderCancellationService::class)->cancel(OrderItem::findOrFail($itemId), 1, 'Gast will nicht');

        $monitor = Livewire::test(ProductionIndex::class)
            ->assertSee('STORNO 1x')
            ->assertSee('(2/2)')
            ->assertDontSee('(3/3)');

        $monitor->call('completeItemUnit', $job->id, $itemId);
        $this->assertNull($job->fresh()->production_completed_at);

        $monitor->call('completeItemUnit', $job->id, $itemId);

        $this->assertNotNull($job->fresh()->production_completed_at);
        $this->assertSame(
            2,
            PrintOutput::query()
                ->where('print_job_id', $job->id)
                ->where('type', PrintOutput::TYPE_PRODUCTION)
                ->count()
        );
    }

    public function test_fully_cancelled_bon_can_be_closed_without_confirmation(): void
    {
        $this->book($this->product('Gulasch', Printer::PRINT_TRIGGER_ON_JOB_COMPLETE));
        $job = $this->job();

        app(OrderCancellationService::class)->cancel(OrderItem::findOrFail($this->itemId($job)), 1, 'Falsch boniert');

        Livewire::test(ProductionIndex::class)
            ->assertSee('Bon abschließen')
            ->call('completeJob', $job->id)
            ->assertSee('Keine offenen Bons');
    }
}
