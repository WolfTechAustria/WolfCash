<?php

namespace Tests\Feature;

use App\Events\PickupBoardChanged;
use App\Livewire\Admin\Tables\Index as TablesIndex;
use App\Livewire\Pickup\Display;
use App\Livewire\Pos\StationaryIndex;
use App\Livewire\Production\Index as ProductionIndex;
use App\Livewire\Production\Pickup as PickupDesk;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PickupTicket;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Printing\ProductionTicketRenderer;
use App\Services\OrderService;
use App\Services\PickupService;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class PickupNumbersTest extends TestCase
{
    use RefreshDatabase;

    private Table $table;

    private ProductionStation $kitchen;

    private ProductionStation $bar;

    protected function setUp(): void
    {
        parent::setUp();

        config(['printing.driver' => 'simulation']);

        $this->table = Table::create(['number' => 'K1', 'name' => 'Kassa 1', 'pickup_numbers' => true]);
        $this->kitchen = ProductionStation::create(['name' => 'Küche']);
        $this->bar = ProductionStation::create(['name' => 'Bar']);
    }

    private function product(string $name, ?ProductionStation $station = null, ?string $trigger = Printer::PRINT_TRIGGER_ON_JOB_COMPLETE): Product
    {
        $printer = $trigger === null
            ? null
            : Printer::create(['name' => $name.' Drucker', 'is_active' => true, 'print_trigger' => $trigger]);

        $category = ProductCategory::create([
            'product_group_id' => ProductGroup::firstOrCreate(['name' => 'Speisen'])->id,
            'printer_id' => $printer?->id,
            'production_station_id' => ($station ?? $this->kitchen)->id,
            'name' => $name,
        ]);

        return Product::create([
            'name' => $name,
            'price' => 10,
            'available_quantity' => -1,
            'is_active' => true,
            'print_mode' => Product::PRINT_GROUPED,
            'product_category_id' => $category->id,
        ]);
    }

    /**
     * @param  array<int, Product>  $products
     */
    private function book(array $products, ?Table $table = null): Order
    {
        return app(OrderService::class)->createOrder(
            ($table ?? $this->table)->id,
            array_map(fn (Product $product) => ['id' => $product->id, 'quantity' => 1, 'price' => 10], $products),
            app(PrintService::class),
        );
    }

    public function test_numbers_are_issued_per_booking_and_restart_daily(): void
    {
        $burger = $this->product('Burger');

        $first = $this->book([$burger]);
        $second = $this->book([$burger]);

        $this->assertSame(1, $first->getRelation('issuedPickupTicket')->number);
        $this->assertSame(2, $second->getRelation('issuedPickupTicket')->number);
        // gleiche Bestellung am Tisch, aber je Bonieren eine eigene Nummer
        $this->assertSame($first->id, $second->id);
        $this->assertSame(2, OrderItem::query()->whereNotNull('pickup_ticket_id')->count());

        $this->travelTo(now()->addDay());

        $next = $this->book([$burger]);
        $this->assertSame(1, $next->getRelation('issuedPickupTicket')->number);
    }

    public function test_tables_without_switch_get_no_number(): void
    {
        $table = Table::create(['number' => '5', 'name' => 'Tisch 5']);

        $order = $this->book([$this->product('Burger')], $table);

        $this->assertNull($order->getRelation('issuedPickupTicket'));
        $this->assertSame(0, PickupTicket::count());
        $this->assertArrayHasKey('pickup_number', PrintJob::firstOrFail()->payload);
        $this->assertNull(PrintJob::firstOrFail()->payload['pickup_number']);
    }

    public function test_number_is_on_production_ticket_and_monitor(): void
    {
        $this->book([$this->product('Burger')]);

        $job = PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->firstOrFail();
        $this->assertSame(1, $job->payload['pickup_number']);

        $lines = array_map('strval', app(ProductionTicketRenderer::class)->render($job)[0]->lines);
        $this->assertContains('ABHOLNUMMER', $lines);
        $this->assertContains('1', $lines);

        Livewire::test(ProductionIndex::class)->assertSee('ABHOLNUMMER')->assertSee('Ausgabe');
    }

    public function test_ticket_becomes_ready_when_all_kitchen_bons_are_done(): void
    {
        Event::fake([PickupBoardChanged::class]);

        $this->book([$this->product('Burger'), $this->product('Cocktail', $this->bar)]);

        $ticket = PickupTicket::firstOrFail();
        $jobs = PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->orderBy('id')->get();
        $this->assertCount(2, $jobs);

        $monitor = Livewire::test(ProductionIndex::class);

        $monitor->call('completeJob', $jobs[0]->id);
        $this->assertSame(PickupTicket::STATUS_PREPARING, $ticket->fresh()->status);

        $monitor->call('completeGroupedItem', $jobs[1]->id, (int) $jobs[1]->payload['items'][0]['order_item_id']);
        $this->assertSame(PickupTicket::STATUS_READY, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->ready_at);

        Event::assertDispatched(PickupBoardChanged::class);
    }

    public function test_without_monitor_bons_the_desk_marks_ready_and_collected(): void
    {
        // sofort gedruckt → nicht am Monitor, Ausgabe meldet von Hand
        $this->book([$this->product('Pommes', trigger: Printer::PRINT_TRIGGER_IMMEDIATE)]);
        $ticket = PickupTicket::firstOrFail();

        app(PickupService::class)->syncOrder($ticket->order_id);
        $this->assertSame(PickupTicket::STATUS_PREPARING, $ticket->fresh()->status);

        $desk = Livewire::test(PickupDesk::class)->assertSee('Pommes')->assertSee('Fertig');

        $desk->call('markReady', $ticket->id);
        $this->assertSame(PickupTicket::STATUS_READY, $ticket->fresh()->status);

        $desk->call('markCollected', $ticket->id);
        $this->assertSame(PickupTicket::STATUS_COLLECTED, $ticket->fresh()->status);

        $desk->call('undo', $ticket->id);
        $this->assertSame(PickupTicket::STATUS_READY, $ticket->fresh()->status);
    }

    public function test_display_shows_columns_and_hides_expired_numbers(): void
    {
        Setting::putValue(Setting::PICKUP_READY_MINUTES, 10);

        $burger = $this->product('Burger');
        $cocktail = $this->product('Cocktail', $this->bar);

        $this->book([$burger]);
        $this->book([$cocktail]);

        $service = app(PickupService::class);
        $service->markReady(PickupTicket::where('number', 2)->firstOrFail());

        $board = $service->board();
        $this->assertSame([1], $board['preparing']->pluck('number')->all());
        $this->assertSame([2], $board['ready']->pluck('number')->all());

        // Filter nach Station
        $this->assertSame([], $service->board($this->kitchen->id)['ready']->pluck('number')->all());
        $this->assertSame([2], $service->board($this->bar->id)['ready']->pluck('number')->all());

        Livewire::test(Display::class)->assertSee('In Arbeit')->assertSee('Abholbereit');

        $this->travel(11)->minutes();

        $this->assertTrue($service->board()['ready']->isEmpty());
        $this->assertSame(PickupTicket::STATUS_COLLECTED, PickupTicket::where('number', 2)->value('status'));
    }

    public function test_fully_cancelled_numbers_disappear(): void
    {
        $this->book([$this->product('Burger')]);

        OrderItem::query()->update(['cancelled_quantity' => 1]);

        $this->assertTrue(app(PickupService::class)->board()['preparing']->isEmpty());
    }

    public function test_stationary_till_shows_number_and_prints_it(): void
    {
        $printer = Printer::create(['name' => 'Kassa-Drucker', 'is_active' => true, 'print_trigger' => Printer::PRINT_TRIGGER_IMMEDIATE]);
        $this->table->update(['is_stationary' => true, 'printer_id' => $printer->id]);
        $burger = $this->product('Burger', trigger: null);

        $component = Livewire::actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->test(StationaryIndex::class, ['table' => $this->table])
            ->call('addProduct', $burger->id)
            ->call('bonieren')
            ->assertSet('pickupNumber', 1)
            ->assertSee('Abholnummer');

        $job = PrintJob::query()->where('type', PrintJob::TYPE_STATIONARY_ORDER)->firstOrFail();
        $this->assertSame(1, $job->payload['pickup_number']);

        $component->call('closePickupNumber')->assertSet('pickupNumber', null);
    }

    public function test_receipt_shows_pickup_number_of_paid_items(): void
    {
        $order = $this->book([$this->product('Burger')]);
        $item = $order->items->first();

        $payment = \App\Models\Payment::create(['order_id' => $order->id, 'amount' => 10, 'payment_method' => \App\Models\Payment::CASH]);

        $job = app(\App\Services\PaymentReceiptService::class)->createAndDispatch(
            payment: $payment,
            order: $order,
            items: [['order_item_id' => $item->id, 'name' => 'Burger', 'quantity' => 1, 'unit_price' => 10, 'total' => 10]],
        );

        $this->assertSame([1], $job->payload['pickup_numbers']);
    }

    public function test_admin_toggles_pickup_numbers_per_table(): void
    {
        $table = Table::create(['number' => '9', 'name' => 'Tisch 9']);

        Livewire::actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->test(TablesIndex::class)
            ->assertSee('Abholnummer aus')
            ->call('togglePickupNumbers', $table->id);

        $this->assertTrue($table->fresh()->pickup_numbers);
    }
}
