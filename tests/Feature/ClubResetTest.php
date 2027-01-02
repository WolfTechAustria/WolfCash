<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\Products\Index as Products;
use App\Livewire\Admin\SystemReset\Index as SystemReset;
use App\Models\ActivityLog;
use App\Models\CashCount;
use App\Models\CashRegister;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PricePromotion;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Table;
use App\Models\User;
use App\Services\ClubResetService;
use App\Services\SystemResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Zurücksetzen je Verein und „Nur Speisekarte“.
 */
class ClubResetTest extends TestCase
{
    use RefreshDatabase;

    private Club $ff;

    private Club $mv;

    private ProductGroup $shared;

    private ProductGroup $mvGroup;

    private Product $ffBier;

    private Product $mvBier;

    private Product $mvKuchen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ff = Club::default();
        $this->ff->update(['name' => 'Feuerwehr', 'short_name' => 'FF']);
        $this->mv = Club::create(['name' => 'Musikverein', 'short_name' => 'MV']);

        $this->shared = ProductGroup::create(['name' => 'Getränke']);
        $this->mvGroup = ProductGroup::create(['name' => 'Süßes', 'club_id' => $this->mv->id]);

        $this->ffBier = $this->product('Zwickl', $this->shared, null);
        $this->mvBier = $this->product('Pils', $this->shared, $this->mv);
        $this->mvKuchen = $this->product('Kuchen', $this->mvGroup, $this->mv);
    }

    private function product(string $name, ProductGroup $group, ?Club $club): Product
    {
        $category = ProductCategory::create([
            'product_group_id' => $group->id, 'name' => 'Kat '.$name, 'club_id' => $club?->id, 'tax_rate' => 20,
        ]);

        return Product::create([
            'name' => $name, 'price' => 5, 'available_quantity' => -1, 'is_active' => true,
            'product_category_id' => $category->id,
        ]);
    }

    /** @param  list<Product>  $products */
    private function order(string $day, array $products, ?Club $collector = null, ?string $paidOn = null): Order
    {
        $this->travelTo($day.' 18:00:00');
        $table = Table::firstOrCreate(['number' => '1']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_PAID]);

        foreach ($products as $product) {
            OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'price' => 5]);
        }

        $this->travelTo(($paidOn ?? $day).' 19:00:00');
        Payment::create([
            'order_id' => $order->id, 'amount' => 5 * count($products), 'payment_method' => Payment::CASH,
            'club_id' => Club::normalizeId($collector),
        ]);
        $this->travelBack();

        return $order;
    }

    private function closing(string $day, Club ...$clubs): DailyClosing
    {
        return DailyClosing::create(['business_date' => $day, 'closed_at' => now(), 'snapshot' => [
            'clubs' => ['clubs' => array_map(fn (Club $club) => ['id' => $club->id, 'name' => $club->name], $clubs)],
        ]]);
    }

    private function admin(?Club $club = null): User
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $club?->id]);
        $this->actingAs($user);

        return $user;
    }

    private function resetClub(array $categories, Club $club): void
    {
        app(ClubResetService::class)->reset($categories, $club);
    }

    public function test_menu_reset_keeps_structure_and_old_sales(): void
    {
        $order = $this->order('2026-08-01', [$this->ffBier]);
        $promotion = PricePromotion::create(['name' => 'Happy', 'is_active' => true, 'weekdays' => [1], 'starts_time' => '17:00',
            'ends_time' => '19:00', 'type' => PricePromotion::TYPE_PRICE, 'value' => 3]);
        $promotion->products()->sync([$this->ffBier->id]);

        app(SystemResetService::class)->reset([SystemResetService::CATEGORY_MENU]);

        $this->assertSame(0, Product::count());
        $this->assertSame(3, ProductCategory::count());
        $this->assertSame(2, ProductGroup::count());
        $this->assertSame(0, PricePromotion::count());
        $this->assertSame('Zwickl', $order->items()->sole()->product->name);

        // Nie verkaufte Produkte sind ganz weg, verkaufte nur gelöscht
        $this->assertSame([$this->ffBier->id], Product::withTrashed()->pluck('id')->all());

        // Mit den Umsätzen verschwindet auch der Rest
        app(SystemResetService::class)->reset([SystemResetService::CATEGORY_SALES]);
        $this->assertSame(0, Product::withTrashed()->count());
    }

    public function test_deleting_a_single_product_keeps_its_sales(): void
    {
        $order = $this->order('2026-08-01', [$this->ffBier]);
        $deposit = $this->product('Becher', $this->shared, null);
        $this->mvBier->update(['deposit_product_id' => $deposit->id]);
        $this->admin();

        Livewire::test(Products::class)->call('delete', $this->ffBier->id)
            ->assertViewHas('products', fn ($rows) => ! $rows->contains('name', 'Zwickl'))
            ->call('delete', $deposit->id);

        $this->assertSame('Zwickl', $order->items()->sole()->product->name);
        $this->assertNull($this->mvBier->fresh()->deposit_product_id);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Zwickl');
    }

    public function test_club_menu_reset_leaves_other_clubs_alone(): void
    {
        $this->resetClub(['menu'], $this->mv);

        $this->assertSame(['Zwickl'], Product::pluck('name')->all());
        $this->assertSame(3, ProductCategory::count());

        $this->resetClub(['menu'], $this->ff);
        $this->assertSame(0, Product::count());
    }

    public function test_club_structure_reset_keeps_shared_groups_and_sales(): void
    {
        $order = $this->order('2026-08-01', [$this->mvKuchen], $this->mv);
        $mixedGroup = ProductGroup::create(['name' => 'Bar', 'club_id' => $this->mv->id]);
        $this->product('Schnaps', $mixedGroup, $this->ff);

        $this->resetClub(['products'], $this->mv);

        $this->assertEqualsCanonicalizing(['Zwickl', 'Schnaps'], Product::pluck('name')->all());
        $this->assertSame(0, ProductCategory::where('club_id', $this->mv->id)->count());
        $this->assertEqualsCanonicalizing(['Getränke', 'Bar'], ProductGroup::pluck('name')->all());

        $item = $order->items()->sole();
        $this->assertSame('Kuchen', $item->product->name);
        $this->assertSame($this->mv->id, $item->club_id);
    }

    public function test_club_sales_reset_only_removes_days_of_this_club(): void
    {
        $own = $this->order('2026-08-01', [$this->mvBier], $this->mv);
        $sharedOwn = $this->order('2026-08-02', [$this->mvBier], $this->mv);
        $sharedForeign = $this->order('2026-08-02', [$this->ffBier]);
        $foreign = $this->order('2026-08-03', [$this->ffBier]);
        // Am eigenen Tag boniert, am gemeinsamen Tag bezahlt
        $late = $this->order('2026-08-04', [$this->mvBier], $this->mv, '2026-08-02');

        $ownClosing = $this->closing('2026-08-01', $this->mv);
        $this->closing('2026-08-02', $this->ff, $this->mv);
        $this->closing('2026-08-03', $this->ff);
        $this->closing('2026-08-04', $this->mv);

        foreach (['2026-08-01' => $this->mv, '2026-08-02' => $this->mv, '2026-08-03' => $this->ff] as $day => $club) {
            CashCount::create(['business_date' => $day, 'holder_name' => 'K', 'opened_at' => $day, 'club_id' => Club::normalizeId($club)]);
        }

        $counts = app(ClubResetService::class)->counts(['sales'], $this->mv)['sales'];
        $this->assertSame(
            ['Bestellungen' => 1, 'Zahlungen' => 1, 'Tagesabschlüsse' => 1, 'Kassenstürze' => 1, 'Bleiben (gemeinsame Tage)' => 2],
            $counts,
        );

        $this->resetClub(['sales'], $this->mv);

        $this->assertEqualsCanonicalizing(
            [$sharedOwn->id, $sharedForeign->id, $foreign->id, $late->id],
            Order::pluck('id')->all(),
        );
        $this->assertFalse(Payment::where('order_id', $own->id)->exists());
        $this->assertNull(DailyClosing::find($ownClosing->id));
        $this->assertSame(3, DailyClosing::count());
        $this->assertSame(2, CashCount::count());
    }

    public function test_default_club_sales_reset_and_foreign_collector(): void
    {
        $own = $this->order('2026-08-01', [$this->ffBier]);
        // Eigener Artikel, aber der andere Verein hat kassiert
        $collected = $this->order('2026-08-02', [$this->ffBier], $this->mv);
        $foreign = $this->order('2026-08-03', [$this->mvBier], $this->mv);

        $this->resetClub(['sales'], $this->ff);

        $this->assertFalse(Order::whereKey($own->id)->exists());
        $this->assertEqualsCanonicalizing([$collected->id, $foreign->id], Order::pluck('id')->all());
    }

    public function test_closed_day_of_another_club_protects_its_orders(): void
    {
        // Die Umsätze des anderen Vereins stehen nur noch im Abschluss
        $order = $this->order('2026-08-01', [$this->mvBier], $this->mv);
        $this->closing('2026-08-01', $this->ff, $this->mv);

        $this->resetClub(['sales'], $this->mv);

        $this->assertTrue(Order::whereKey($order->id)->exists());
        $this->assertSame(1, DailyClosing::count());
    }

    public function test_active_rksv_register_blocks_only_its_own_club(): void
    {
        $order = $this->order('2026-08-01', [$this->mvBier], $this->mv);
        DB::table('cash_registers')->insert([
            'club_id' => $this->mv->id, 'register_id' => 'MV-1', 'aes_key' => 'x', 'status' => CashRegister::STATUS_ACTIVE,
        ]);

        try {
            $this->resetClub(['sales', 'menu'], $this->mv);
            $this->fail('RKSV-Sperre fehlt');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('RKSV', $exception->getMessage());
        }

        $this->assertTrue(Order::whereKey($order->id)->exists());
        $this->assertSame(3, Product::count());

        // Nur die Speisekarte geht trotzdem, und der andere Verein ist frei
        $this->resetClub(['menu'], $this->mv);
        $this->resetClub(['sales'], $this->ff);
        $this->assertSame(1, Product::count());
    }

    public function test_club_device_reset_respects_lock_and_owner(): void
    {
        foreach ([['FF', null, false], ['MV', $this->mv->id, false], ['MV Stamm', $this->mv->id, true]] as [$name, $club, $protected]) {
            Device::create(['name' => $name, 'fingerprint' => $name, 'status' => DeviceStatus::Approved, 'club_id' => $club, 'delete_protected' => $protected]);
        }
        Device::create(['name' => 'Neu', 'fingerprint' => 'neu', 'status' => DeviceStatus::Pending]);

        $this->resetClub(['devices'], $this->mv);
        $this->assertEqualsCanonicalizing(['FF', 'MV Stamm', 'Neu'], Device::pluck('name')->all());

        $this->resetClub(['devices'], $this->ff);
        $this->assertEqualsCanonicalizing(['MV Stamm', 'Neu'], Device::pluck('name')->all());
    }

    public function test_club_admin_resets_only_own_data(): void
    {
        $this->admin($this->mv);
        Table::create(['number' => '7']);

        $this->get(route('admin.system-reset'))->assertOk()
            ->assertSee('Vereinsdaten zurücksetzen')
            ->assertDontSee('Daten löschen von')
            ->assertDontSee('Drucker & Arbeitsplätze');

        Livewire::test(SystemReset::class)->call('pickClub', $this->ff->id)->assertForbidden();
        Livewire::test(SystemReset::class)->call('pickClub', null)->assertForbidden();

        // Gemeinsame Bereiche lassen sich auch von Hand nicht einschalten
        Livewire::test(SystemReset::class)
            ->set('resetTables', true)->set('resetSettings', true)->set('resetActivityLog', true)->set('resetPrinting', true)
            ->set('confirmationText', 'LÖSCHEN')
            ->call('confirmReset')->assertHasErrors('reset');
        $this->assertTrue(Table::where('number', '7')->exists());

        Livewire::test(SystemReset::class)
            ->set('resetMenu', true)->set('resetTables', true)
            ->set('confirmationText', 'LÖSCHEN')
            ->call('confirmReset')->assertHasNoErrors()->assertSee('nur Musikverein');

        $this->assertSame(['Zwickl'], Product::pluck('name')->all());
        $this->assertTrue(Table::where('number', '7')->exists());
        $this->assertStringContainsString('Musikverein', ActivityLog::where('event', ActivityLog::SYSTEM_RESET)->sole()->description);
    }

    public function test_global_admin_picks_the_club(): void
    {
        $this->admin();

        Livewire::test(SystemReset::class)
            ->assertSee('Daten löschen von')->assertSee('Drucker & Arbeitsplätze')
            ->set('resetTables', true)
            ->call('pickClub', $this->mv->id)
            ->assertSet('resetTables', false)->assertDontSee('Drucker & Arbeitsplätze')
            ->call('selectAll')
            ->assertSet('resetTables', false)->assertSet('resetSettings', false)->assertSet('resetProducts', true)
            ->call('deselectAll')
            ->set('resetProducts', true)->assertSet('resetSales', false)
            ->set('confirmationText', 'LÖSCHEN')
            ->call('confirmReset')->assertHasNoErrors();

        $this->assertSame(['Zwickl'], Product::pluck('name')->all());
    }

    public function test_removed_club_never_turns_into_all_clubs(): void
    {
        $this->admin();
        $component = Livewire::test(SystemReset::class)->call('pickClub', $this->mv->id)->set('resetMenu', true);

        Product::query()->forceDelete();
        ProductCategory::query()->delete();
        $this->mv->delete();
        $this->product('Neu', $this->shared, null);

        $component->set('confirmationText', 'LÖSCHEN')->assertNotFound();
        $this->assertSame(1, Product::count());
    }

    public function test_all_clubs_menu_reset_does_not_force_sales(): void
    {
        $this->admin();
        $this->order('2026-08-01', [$this->ffBier]);

        Livewire::test(SystemReset::class)
            ->set('resetMenu', true)->assertSet('resetSales', false)
            ->set('confirmationText', 'LÖSCHEN')
            ->call('confirmReset')->assertHasNoErrors();

        $this->assertSame(0, Product::count());
        $this->assertSame(1, Order::count());
        $this->assertSame(3, ProductCategory::count());
    }

    public function test_club_export_contains_only_own_rows_and_no_device_keys(): void
    {
        $this->order('2026-08-01', [$this->mvBier], $this->mv);
        $this->order('2026-08-02', [$this->ffBier]);
        Device::create(['name' => 'MV', 'fingerprint' => 'geheim', 'status' => DeviceStatus::Approved, 'club_id' => $this->mv->id]);

        $export = app(ClubResetService::class)->exportData(['sales', 'products', 'devices'], $this->mv);

        $this->assertCount(1, $export['data']['orders']);
        $this->assertCount(1, $export['data']['payments']);
        $this->assertEqualsCanonicalizing(['Pils', 'Kuchen'], $export['data']['products']->pluck('name')->all());
        $this->assertStringNotContainsString('geheim', json_encode($export));
    }

    public function test_staff_has_no_access(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF, 'club_id' => $this->mv->id]));

        $this->get(route('admin.system-reset'))->assertForbidden();
    }
}
