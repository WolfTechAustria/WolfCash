<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\Cancellations\Index as Cancellations;
use App\Livewire\Admin\CashCounts\Index as CashCounts;
use App\Livewire\Admin\Clubs\Index as Clubs;
use App\Livewire\Admin\DailyClosings\Index as DailyClosings;
use App\Livewire\Admin\DailySummary\Index as DailySummary;
use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Admin\Orders\Index as Orders;
use App\Livewire\Admin\Orders\Show as OrderShow;
use App\Livewire\Admin\PricePromotions\Index as Promotions;
use App\Livewire\Admin\PrintJobs\Index as PrintJobs;
use App\Livewire\Admin\ProductReports\Index as ProductReports;
use App\Livewire\Admin\Products\Index as Products;
use App\Livewire\Admin\StaffMessages\Index as Messages;
use App\Livewire\Admin\Training\Index as Training;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Models\PricePromotion;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\CashCountService;
use App\Services\DailyClosingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Abwechselnde Vereine: Umschaltung „Wer kassiert?“ und die Zusage,
 * dass kein Vereins-Login Umsätze oder Produkte der anderen sieht.
 */
class ClubSeparationTest extends TestCase
{
    use RefreshDatabase;

    private Club $feuerwehr;

    private Club $musik;

    private Product $bier;

    private Product $schnitzel;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->feuerwehr = Club::default();
        $this->feuerwehr->update(['name' => 'Feuerwehr']);
        $this->musik = Club::create(['name' => 'Musikverein']);

        $group = ProductGroup::create(['name' => 'Fest']);
        $bar = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Ausschank']);
        $kueche = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Grillstand', 'club_id' => $this->musik->id]);

        $this->bier = $this->product('Zwicklbier', 5, $bar);
        $this->schnitzel = $this->product('Schnitzel', 12, $kueche);
    }

    private function product(string $name, float $price, ProductCategory $category, bool $deposit = false): Product
    {
        return Product::create([
            'name' => $name, 'price' => $price, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $category->id, 'is_deposit' => $deposit,
        ]);
    }

    private function user(?Club $club, string $role = User::ROLE_STAFF): User
    {
        return User::factory()->create(['role' => $role, 'club_id' => $club?->id]);
    }

    private function device(string $name, ?Club $club = null): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(), 'fingerprint' => 'fp-'.$name, 'name' => $name,
            'platform' => 'android', 'status' => DeviceStatus::Approved,
            'club_id' => Club::normalizeId($club), 'api_token' => 'token-'.$name,
        ]);
    }

    /**
     * @param  list<array{0: Product, 1: int}>  $lines
     */
    private function order(array $lines, bool $paid = true, ?Device $device = null): Order
    {
        $table = Table::create(['number' => (string) random_int(100, 99999)]);
        $order = Order::create(['table_id' => $table->id, 'status' => $paid ? Order::STATUS_PAID : Order::STATUS_OPEN]);
        $total = 0;

        foreach ($lines as [$product, $quantity]) {
            OrderItem::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity,
                'price' => $product->price, 'paid_at' => $paid ? now() : null, 'device_id' => $device?->id,
            ]);
            $total += $product->price * $quantity;
        }

        if ($paid) {
            $payment = Payment::create([
                'order_id' => $order->id, 'amount' => $total, 'payment_method' => Payment::CASH,
                'device_id' => $device?->id,
                'club_id' => Payment::collectingClubId(false, $device?->id),
            ]);
            $order->items()->update(['payment_id' => $payment->id]);
        }

        $order->update(['total' => $total]);

        return $order;
    }

    private function onlyMusik(): void
    {
        $this->feuerwehr->update(['is_active' => false]);
        $this->musik->update(['is_active' => true]);
    }

    private function onlyFeuerwehr(): void
    {
        $this->feuerwehr->update(['is_active' => true]);
        $this->musik->update(['is_active' => false]);
    }

    /*
    |--------------------------------------------------------------------------
    | Umschaltung
    |--------------------------------------------------------------------------
    */

    public function test_global_admin_switches_between_clubs_and_joint_event(): void
    {
        $this->actingAs($this->user(null, User::ROLE_ADMIN));

        Livewire::test(Clubs::class)
            ->assertSee('Wer kassiert?')
            ->call('switchTo', $this->musik->id)
            ->assertHasNoErrors()
            ->assertSee('Eigene Veranstaltung: Musikverein');
        $this->assertTrue(Club::single()->is($this->musik));

        Livewire::test(Clubs::class)->call('switchTo', $this->feuerwehr->id);
        $this->assertTrue(Club::single()->is($this->feuerwehr));

        // Gesamt-Admin darf auch mit offenen Bestellungen (mit Rückfrage)
        $this->order([[$this->bier, 1]], paid: false);
        Livewire::test(Clubs::class)
            ->assertSee('Noch offene Bestellungen: 1')
            ->call('switchTo', null)
            ->assertHasNoErrors();
        $this->assertTrue(Club::allActive());
    }

    public function test_club_admin_switches_only_to_own_club_without_open_orders(): void
    {
        $this->onlyFeuerwehr();
        $order = $this->order([[$this->bier, 1]], paid: false);

        $this->actingAs($this->user($this->musik, User::ROLE_ADMIN));

        Livewire::test(Clubs::class)
            ->assertSee('Nur Musikverein')
            ->assertDontSee('Alle gemeinsam')
            ->call('switchTo', $this->musik->id)
            ->assertHasErrors('switch');
        $this->assertTrue(Club::single()->is($this->feuerwehr));

        $order->update(['status' => Order::STATUS_PAID]);

        Livewire::test(Clubs::class)->call('switchTo', $this->feuerwehr->id)->assertForbidden();
        Livewire::test(Clubs::class)->call('switchTo', null)->assertForbidden();
        Livewire::test(Clubs::class)->call('switchTo', $this->musik->id)->assertHasNoErrors();

        $this->assertTrue(Club::single()->is($this->musik));
    }

    public function test_staff_cannot_switch(): void
    {
        $this->actingAs($this->user($this->musik));

        Livewire::test(Clubs::class)->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | Kasse und Küche
    |--------------------------------------------------------------------------
    */

    public function test_paused_club_login_cannot_open_pos_or_kitchen(): void
    {
        $this->onlyMusik();

        foreach (['/pos', '/production', '/production/articles', '/production/pickup'] as $url) {
            $this->actingAs($this->user($this->feuerwehr))->get($url)
                ->assertForbidden()
                ->assertSee('Heute kassiert Musikverein')
                ->assertDontSee('Schnitzel');
        }

        $this->actingAs($this->user($this->musik))->get('/pos')->assertOk();
        $this->actingAs($this->user(null))->get('/pos')->assertOk();

        // Gemeinsam: beide dürfen
        $this->feuerwehr->update(['is_active' => true]);
        $this->actingAs($this->user($this->feuerwehr))->get('/pos')->assertOk();
    }

    public function test_livewire_click_of_paused_club_login_is_rejected(): void
    {
        $this->onlyMusik();

        $this->actingAs($this->user($this->feuerwehr))
            ->withHeader('X-Livewire', '1')
            ->get('/pos')
            ->assertStatus(EnsureFloorDevice::LIVEWIRE_STATUS);
    }

    public function test_approved_device_keeps_working_with_paused_club_login(): void
    {
        $this->onlyMusik();
        $device = $this->device('Kassa');

        $this->actingAs($this->user($this->feuerwehr))
            ->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get('/pos')
            ->assertOk();
    }

    public function test_paused_club_cannot_send_messages_or_start_training(): void
    {
        $this->onlyMusik();
        $device = $this->device('Kassa', $this->feuerwehr);

        $this->actingAs($this->user($this->feuerwehr));
        Livewire::test(Messages::class)->set('body', 'Hallo')->call('send')->assertForbidden();
        Livewire::test(Training::class)->call('toggle', $device->id)->assertNotFound();
        $this->assertFalse((bool) $device->fresh()->training_mode);

        // Der kassierende Verein bedient auch fremd zugeordnete Geräte
        $this->actingAs($this->user($this->musik));
        Livewire::test(Training::class)->call('toggle', $device->id)->assertOk();
        $this->assertTrue((bool) $device->fresh()->training_mode);
    }

    /*
    |--------------------------------------------------------------------------
    | Bestellungen, Stornos, Druckjobs
    |--------------------------------------------------------------------------
    */

    public function test_orders_show_only_own_items(): void
    {
        $foreign = $this->order([[$this->bier, 3]]);
        $own = $this->order([[$this->schnitzel, 1]]);
        $mixed = $this->order([[$this->bier, 2], [$this->schnitzel, 2]]);

        $this->actingAs($this->user($this->musik));

        $component = Livewire::test(Orders::class);
        $this->assertEqualsCanonicalizing([$own->id, $mixed->id], collect($component->instance()->orders->items())->pluck('id')->all());
        $this->assertEquals(36.0, $component->instance()->summary['gross']);
        $this->assertEquals(36.0, $component->instance()->summary['paid']);

        $this->get(route('admin.orders.show', $foreign))->assertNotFound();

        $this->get(route('admin.orders.show', $mixed))
            ->assertOk()
            ->assertSee('Schnitzel')
            ->assertDontSee('Zwicklbier')
            ->assertDontSee('34,00');

        // Benutzer ohne Verein sehen weiterhin alles
        $this->actingAs($this->user(null));
        $this->assertCount(3, Livewire::test(Orders::class)->instance()->orders->items());
        $this->get(route('admin.orders.show', $mixed))->assertSee('Zwicklbier')->assertSee('34,00');
    }

    public function test_order_details_stay_limited_after_a_click(): void
    {
        $mixed = $this->order([[$this->bier, 2], [$this->schnitzel, 2]]);
        $foreignItem = $mixed->items()->where('product_id', $this->bier->id)->first();
        $ownItem = $mixed->items()->where('product_id', $this->schnitzel->id)->first();

        $this->actingAs($this->user($this->musik));

        Livewire::test(OrderShow::class, ['order' => $mixed])
            ->call('openCancellation', $foreignItem->id)
            ->assertSet('cancellationItemId', null)
            ->assertDontSee('Zwicklbier')
            ->call('openCancellation', $ownItem->id)
            ->assertSet('cancellationItemId', $ownItem->id)
            ->assertDontSee('Zwicklbier')
            // von der Feuerwehr kassiert
            ->call('reprintReceipt', $mixed->payments()->value('id'))
            ->assertHasErrors('receiptReprint');
    }

    public function test_cancellations_show_only_own_items(): void
    {
        foreach ([$this->bier, $this->schnitzel] as $product) {
            $item = $this->order([[$product, 1]])->items()->first();
            OrderItemCancellation::create([
                'order_item_id' => $item->id, 'quantity' => 1, 'reason' => 'Test', 'cancelled_at' => now(),
            ]);
        }

        $this->actingAs($this->user($this->musik));

        $component = Livewire::test(Cancellations::class)->assertSee('Schnitzel')->assertDontSee('Zwicklbier');
        $this->assertEquals(12.0, $component->instance()->summary['amount']);
    }

    public function test_print_jobs_show_only_own_tickets(): void
    {
        $ticket = function (Order $order, string $name): PrintJob {
            return PrintJob::create([
                'order_id' => $order->id, 'type' => PrintJob::TYPE_PRODUCTION, 'status' => PrintJob::STATUS_FAILED,
                'ready_to_print' => false, 'show_on_monitor' => true,
                'payload' => ['order_id' => $order->id, 'items' => $order->items()->with('product')->get()->map(fn (OrderItem $item) => [
                    'order_item_id' => $item->id, 'name' => $item->product->name, 'quantity' => 1,
                ])->all()],
            ]);
        };

        $foreign = $ticket($this->order([[$this->bier, 1]]), 'a');
        $own = $ticket($this->order([[$this->schnitzel, 1]]), 'b');
        $mixed = $ticket($this->order([[$this->bier, 1], [$this->schnitzel, 1]]), 'c');

        $this->actingAs($this->user($this->musik));

        $component = Livewire::test(PrintJobs::class);
        $this->assertSame([$own->id], $component->viewData('jobs')->pluck('id')->all());

        foreach ([$foreign, $mixed] as $job) {
            Livewire::test(PrintJobs::class)->call('markPrinted', $job->id)->assertNotFound();
            Livewire::test(PrintJobs::class)->call('retry', $job->id)->assertNotFound();
        }

        $this->assertSame(1, Livewire::test(Dashboard::class)->viewData('operations')['print_jobs_failed_today']);

        $this->actingAs($this->user(null));
        $this->assertCount(3, Livewire::test(PrintJobs::class)->viewData('jobs'));
    }

    /*
    |--------------------------------------------------------------------------
    | Produkte und Auswertungen
    |--------------------------------------------------------------------------
    */

    public function test_product_pages_never_name_foreign_products(): void
    {
        $this->product('Krugpfand', 2, $this->bier->category, deposit: true);
        $promotion = PricePromotion::create([
            'name' => 'Bieraktion', 'type' => PricePromotion::TYPE_PRICE, 'value' => 4,
            'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'starts_time' => '10:00', 'ends_time' => '12:00', 'is_active' => true,
        ]);
        $promotion->products()->sync([$this->bier->id]);

        $this->actingAs($this->user($this->musik, User::ROLE_ADMIN));

        Livewire::test(Products::class)->assertSee('Schnitzel')->assertDontSee('Zwicklbier')->assertDontSee('Krugpfand');
        Livewire::test(Promotions::class)->assertDontSee('Zwicklbier')->assertDontSee('Bieraktion');
        Livewire::test(ProductReports::class)->assertSee('Grillstand')->assertDontSee('Ausschank');

        // Gesamt-Admin wählt weiterhin jedes Pfand
        $this->actingAs($this->user(null, User::ROLE_ADMIN));
        Livewire::test(Products::class)->assertSee('Krugpfand');
    }

    public function test_default_club_does_not_see_promotions_for_foreign_products(): void
    {
        $promotion = PricePromotion::create([
            'name' => 'Schnitzeltag', 'type' => PricePromotion::TYPE_PRICE, 'value' => 9,
            'weekdays' => [1], 'starts_time' => '10:00', 'ends_time' => '12:00', 'is_active' => true,
        ]);
        $promotion->products()->sync([$this->schnitzel->id]);

        $this->actingAs($this->user($this->feuerwehr, User::ROLE_ADMIN));
        Livewire::test(Promotions::class)->assertDontSee('Schnitzeltag')->assertDontSee('Schnitzel');
    }

    public function test_dashboard_counts_only_own_club(): void
    {
        $this->order([[$this->bier, 4]]);
        $this->order([[$this->bier, 1]], paid: false);

        $this->actingAs($this->user($this->musik));

        $kpis = Livewire::test(Dashboard::class)->assertDontSee('Zwicklbier')->viewData('kpis');

        foreach (['revenue_today', 'payments_today', 'orders_today', 'orders_open', 'open_amount', 'tables_occupied', 'cancellations_count'] as $key) {
            $this->assertEquals(0, $kpis[$key], $key);
        }
    }

    public function test_closed_day_never_shows_total_of_other_club(): void
    {
        $this->onlyMusik();
        $this->order([[$this->schnitzel, 7]]);
        app(DailyClosingService::class)->close(today(), null);

        $this->actingAs($this->user($this->feuerwehr));

        Livewire::test(DailySummary::class)->assertDontSee('84,00');
        Livewire::test(Dashboard::class)->assertDontSee('84,00');
        Livewire::test(DailyClosings::class)->assertDontSee('84,00');
        $this->get(route('admin.daily-closings.show', DailyClosing::query()->first()))
            ->assertOk()->assertDontSee('84,00')->assertDontSee('Schnitzel');
    }

    public function test_cash_count_belongs_to_the_club_that_collected(): void
    {
        Setting::putValue('feature_cash_counts', true);
        $this->onlyMusik();

        // Gerät ist der Feuerwehr zugeordnet, heute kassiert der Musikverein
        $device = $this->device('Kassa 1', $this->feuerwehr);
        $this->order([[$this->schnitzel, 7]], device: $device);

        $service = app(CashCountService::class);
        $this->assertCount(0, $service->holders(today(), $this->user($this->feuerwehr), withDevices: true));
        $this->assertCount(1, $service->holders(today(), $this->user($this->musik), withDevices: true));

        $this->actingAs($this->user($this->feuerwehr));
        Livewire::test(CashCounts::class)->assertDontSee('84,00')->call('openCount', 'd'.$device->id)->assertNotFound();

        $count = $service->count('d'.$device->id, today(), [], null, null);
        $this->assertSame($this->musik->id, $count->club_id);
        $this->assertSame([$this->musik->id], array_column($service->snapshot(today()), 'club_id'));
        $this->assertSame(1, CashCount::query()->count());
    }

    /*
    |--------------------------------------------------------------------------
    | Tagesabschluss durch den Verein
    |--------------------------------------------------------------------------
    */

    public function test_club_closes_its_own_day(): void
    {
        $this->onlyMusik();
        $this->order([[$this->schnitzel, 1]]);

        $this->actingAs($this->user($this->musik));

        Livewire::test(DailySummary::class)
            ->assertSee('Tagesabschluss durchführen')
            ->call('closeDay')
            ->assertHasNoErrors();

        $this->assertSame(1, DailyClosing::query()->count());
    }

    public function test_club_cannot_close_shared_foreign_or_empty_day(): void
    {
        $this->onlyMusik();
        $user = $this->user($this->musik);
        $this->actingAs($user);

        // leer
        Livewire::test(DailySummary::class)->call('closeDay')->assertHasErrors('dailyClosing');

        // beide Vereine hatten heute Umsatz
        $this->order([[$this->schnitzel, 1]]);
        $this->onlyFeuerwehr();
        $this->order([[$this->bier, 1]]);
        $this->onlyMusik();
        Livewire::test(DailySummary::class)->assertDontSee('Tagesabschluss durchführen')->call('closeDay')->assertHasErrors('dailyClosing');

        // nur eigener Umsatz, aber gerade kassieren beide
        Payment::query()->where('club_id', null)->delete();
        OrderItem::query()->where('club_id', null)->delete();
        $this->feuerwehr->update(['is_active' => true]);
        Livewire::test(DailySummary::class)->call('closeDay')->assertHasErrors('dailyClosing');

        // anderer Verein
        $this->onlyMusik();
        $this->actingAs($this->user($this->feuerwehr));
        Livewire::test(DailySummary::class)->call('closeDay')->assertHasErrors('dailyClosing');

        $this->assertSame(0, DailyClosing::query()->count());
    }
}
