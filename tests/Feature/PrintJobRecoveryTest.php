<?php

namespace Tests\Feature;

use App\Jobs\ProcessPrintJob;
use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Models\Table;
use App\Printing\PrintTransport;
use App\Printing\RenderedPrint;
use App\Services\OrderService;
use App\Services\PrintJobProcessor;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * print:process als Auffangnetz und die Reservierung, die doppelte
 * Ausdrucke zwischen Druck-Worker und Befehl verhindert.
 */
class PrintJobRecoveryTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<int> IDs der Drucker, an die gesendet wurde */
    private array $printed = [];

    protected function setUp(): void
    {
        parent::setUp();

        $printed = &$this->printed;
        $this->app->instance(PrintTransport::class, new class($printed) implements PrintTransport
        {
            public function __construct(private array &$printed) {}

            public function print(Printer $printer, RenderedPrint $document): void
            {
                $this->printed[] = $printer->id;
            }
        });
    }

    /*
     * Bonieren, ohne dass die Queue den Auftrag gleich druckt: so entsteht
     * ein offener Produktionsbon wie bei gestopptem Druck-Worker.
     */
    private function pendingJob(): PrintJob
    {
        Queue::fake();

        $table = Table::create(['number' => '7', 'name' => 'Tisch 7']);
        $printer = Printer::create(['name' => 'Küche', 'is_active' => true]);
        $station = ProductionStation::create(['name' => 'Küche']);
        $group = ProductGroup::create(['name' => 'Speisen']);
        $category = ProductCategory::create([
            'product_group_id' => $group->id,
            'printer_id' => $printer->id,
            'production_station_id' => $station->id,
            'name' => 'Warm',
        ]);
        $product = Product::create([
            'name' => 'Schnitzel',
            'price' => 12,
            'available_quantity' => -1,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);

        app(OrderService::class)->createOrder(
            $table->id,
            [['id' => $product->id, 'quantity' => 1, 'price' => 12]],
            app(PrintService::class),
        );

        $job = PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->sole();
        $this->assertSame(PrintJob::STATUS_PENDING, $job->status);
        $this->assertTrue($job->ready_to_print);

        return $job;
    }

    public function test_command_prints_job_left_pending(): void
    {
        $job = $this->pendingJob();

        $this->travel(3)->minutes();

        $this->artisan('print:process')->assertSuccessful();

        $this->assertSame(PrintJob::STATUS_PRINTED, $job->refresh()->status);
        $this->assertCount(1, $this->printed);
    }

    public function test_command_leaves_fresh_jobs_to_the_worker(): void
    {
        $job = $this->pendingJob();

        $this->artisan('print:process')
            ->expectsOutput('Keine liegen gebliebenen Druckaufträge.')
            ->assertSuccessful();

        $this->assertSame(PrintJob::STATUS_PENDING, $job->refresh()->status);
        $this->assertSame([], $this->printed);
    }

    public function test_command_respects_limit_option(): void
    {
        $job = $this->pendingJob();
        $this->travel(3)->minutes();

        $this->artisan('print:process', ['--limit' => 1, '--stale' => 1])->assertSuccessful();

        $this->assertSame(PrintJob::STATUS_PRINTED, $job->refresh()->status);
    }

    public function test_job_being_printed_is_not_printed_twice(): void
    {
        $job = $this->pendingJob();

        // Der Druck-Worker hat den Auftrag gerade übernommen.
        PrintJob::whereKey($job->id)->update(['status' => PrintJob::STATUS_PRINTING]);

        $this->assertFalse(app(PrintJobProcessor::class)->process($job->refresh()));
        $this->assertSame([], $this->printed);
        $this->assertSame(PrintJob::STATUS_PRINTING, $job->refresh()->status);
    }

    public function test_only_one_of_two_concurrent_processors_prints(): void
    {
        $job = $this->pendingJob();

        // Beide haben den Auftrag als "pending" geladen.
        $seenByWorker = PrintJob::find($job->id);
        $seenByCommand = PrintJob::find($job->id);

        $this->assertTrue(app(PrintJobProcessor::class)->process($seenByWorker));
        $this->assertFalse(app(PrintJobProcessor::class)->process($seenByCommand));

        $this->assertCount(1, $this->printed);
    }

    public function test_stuck_printing_job_is_taken_over_after_timeout(): void
    {
        $job = $this->pendingJob();
        PrintJob::whereKey($job->id)->update(['status' => PrintJob::STATUS_PRINTING]);

        $this->travel(PrintJobProcessor::STALE_PRINTING_MINUTES + 1)->minutes();

        $this->assertTrue(app(PrintJobProcessor::class)->process($job->refresh()));
        $this->assertSame(PrintJob::STATUS_PRINTED, $job->refresh()->status);
        $this->assertCount(1, $this->printed);
    }

    public function test_queue_job_waits_while_another_process_prints(): void
    {
        $job = $this->pendingJob();
        PrintJob::whereKey($job->id)->update(['status' => PrintJob::STATUS_PRINTING]);

        $queueJob = (new ProcessPrintJob($job->id))->withFakeQueueInteractions();
        $queueJob->handle(app(PrintJobProcessor::class));

        $queueJob->assertReleased(15);
        $this->assertSame([], $this->printed);
    }

    public function test_queue_job_stops_when_already_printed(): void
    {
        $job = $this->pendingJob();
        PrintJob::whereKey($job->id)->update(['status' => PrintJob::STATUS_PRINTED]);

        $queueJob = (new ProcessPrintJob($job->id))->withFakeQueueInteractions();
        $queueJob->handle(app(PrintJobProcessor::class));

        $queueJob->assertNotReleased();
        $this->assertSame([], $this->printed);
    }
}
