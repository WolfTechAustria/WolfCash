<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\CardReaders\Index as CardReaders;
use App\Livewire\Admin\Clubs\Index as Clubs;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\DailySummary\Index as DailySummary;
use App\Livewire\Admin\ProductCategories\Index as Categories;
use App\Livewire\Admin\ProductGroups\Index as Groups;
use App\Livewire\Admin\Products\Index as Products;
use App\Livewire\Pos\Index as PosIndex;
use App\Livewire\SelfOrder\Index as SelfOrderIndex;
use App\Models\CardReader;
use App\Livewire\Admin\Users\Index as Users;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\SelfOrder;
use App\Models\SelfOrderItem;
use App\Models\Setting;
use App\Models\SumUpConnection;
use App\Models\Table;
use App\Models\TableOrderSession;
use App\Models\User;
use App\Services\ClubSettlement;
use App\Services\DailyClosingPdf;
use App\Services\DailyClosingService;
use App\Services\SelfOrderPaymentService;
use App\Services\SumUp\SumUpSettings;
use App\Support\ClosingSnapshot;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * Mehrere Vereine: Umsatz gehört dem Verein der Kategorie, kassiert
 * wird für den Verein von Gerät/Terminal/Tisch; die Differenz weist
 * die Verrechnung aus.
 */
class MultiClubTest extends TestCase
{
    use RefreshDatabase;

    private Club $feuerwehr;

    private Club $musik;

    private Product $bier;

    private Product $schnitzel;

    private ProductCategory $kueche;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        // Standardverein aus der Migration
        $this->feuerwehr = Club::default();
        $this->feuerwehr->update(['name' => 'Feuerwehr']);

        $this->musik = Club::create(['name' => 'Musikverein', 'email' => 'kassier@musik.test']);

        $group = ProductGroup::create(['name' => 'Fest']);

        $bar = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar']);
        $this->kueche = ProductCategory::create([
            'product_group_id' => $group->id,
            'name' => 'Küche',
            'club_id' => $this->musik->id,
        ]);

        $this->bier = Product::create([
            'name' => 'Bier', 'price' => 5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $bar->id,
        ]);

        $this->schnitzel = Product::create([
            'name' => 'Schnitzel', 'price' => 12, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $this->kueche->id,
        ]);
    }

    private function device(string $name, ?Club $club = null): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => $name,
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
            'club_id' => Club::normalizeId($club),
            'api_token' => 'token-'.$name,
        ]);
    }

    /**
     * Bezahlte Bestellung; Positionen als [Produkt, Menge].
     *
     * @param  list<array{0: Product, 1: int}>  $lines
     */
    private function paidOrder(array $lines, ?Device $device, string $method = Payment::CASH): Payment
    {
        $table = Table::create(['number' => (string) random_int(100, 99999)]);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_PAID]);

        $items = collect($lines)->map(fn (array $line) => OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $line[0]->id,
            'quantity' => $line[1],
            'price' => $line[0]->price,
            'paid_at' => now(),
        ]));

        $payment = Payment::create([
            'order_id' => $order->id,
            'amount' => $items->sum(fn (OrderItem $item) => $item->price * $item->quantity),
            'payment_method' => $method,
            'device_id' => $device?->id,
            'club_id' => Payment::collectingClubId(false, $device?->id),
        ]);

        OrderItem::query()->whereKey($items->pluck('id'))->update(['payment_id' => $payment->id]);

        return $payment;
    }

    /*
    |--------------------------------------------------------------------------
    | Zuordnung
    |--------------------------------------------------------------------------
    */

    public function test_order_item_keeps_club_of_category_as_snapshot(): void
    {
        $table = Table::create(['number' => '1']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN]);

        $item = OrderItem::create(['order_id' => $order->id, 'product_id' => $this->schnitzel->id, 'quantity' => 1, 'price' => 12]);
        $beer = OrderItem::create(['order_id' => $order->id, 'product_id' => $this->bier->id, 'quantity' => 1, 'price' => 5]);

        $this->assertSame($this->musik->id, $item->club_id);
        $this->assertNull($beer->club_id, 'Standardverein wird als NULL gespeichert');

        // Späterer Umzug der Kategorie ändert die Historie nicht.
        $this->kueche->update(['club_id' => null]);

        $this->assertSame($this->musik->id, $item->fresh()->club_id);
    }

    public function test_payment_collects_for_club_of_device(): void
    {
        $musikKassa = $this->device('Musik-Kassa', $this->musik);

        $payment = $this->paidOrder([[$this->bier, 1]], $musikKassa);
        $this->assertSame($this->musik->id, $payment->club_id);

        $payment = $this->paidOrder([[$this->bier, 1]], $this->device('Feuerwehr-Kassa', $this->feuerwehr));
        $this->assertNull($payment->club_id);
    }

    /*
    |--------------------------------------------------------------------------
    | Verrechnung
    |--------------------------------------------------------------------------
    */

    public function test_settlement_splits_mixed_payment_and_nets_transfers(): void
    {
        $bar = $this->device('Bar', $this->feuerwehr);
        $kueche = $this->device('Küche', $this->musik);

        // Bar kassiert 2 Bier + 2 Schnitzel bar: 10 € Feuerwehr, 24 € Musik.
        $this->paidOrder([[$this->bier, 2], [$this->schnitzel, 2]], $bar);

        // Küche kassiert 4 Bier mit Karte: 20 € gehören der Feuerwehr.
        $this->paidOrder([[$this->bier, 4]], $kueche, Payment::CARD);

        // Bon und Auf Haus bewegen kein Geld.
        $this->paidOrder([[$this->schnitzel, 1]], $bar, Payment::VOUCHER);
        $this->paidOrder([[$this->schnitzel, 1]], $bar, Payment::HOUSE);

        $result = app(ClubSettlement::class)->build(
            Payment::query()->with(['items', 'order.items'])->get()
        );

        $rows = collect($result['clubs'])->keyBy('name');

        $this->assertEquals(30.0, $rows['Feuerwehr']['revenue']);
        $this->assertEquals(36.0, $rows['Musikverein']['revenue'], '24 € bar + 12 € Auf Haus, ohne Bon');
        $this->assertEquals(34.0, $rows['Feuerwehr']['cash']);
        $this->assertEquals(20.0, $rows['Musikverein']['card']);
        $this->assertEquals(12.0, $rows['Feuerwehr']['voucher']);

        // Feuerwehr hat 24 € der Musik, Musik 20 € der Feuerwehr: 4 € Saldo.
        $this->assertSame([[
            'from_id' => $this->feuerwehr->id,
            'from' => 'Feuerwehr',
            'to_id' => $this->musik->id,
            'to' => 'Musikverein',
            'amount' => 4.0,
        ]], $result['transfers']);
    }

    public function test_daily_closing_stores_settlement_and_club_view(): void
    {
        $bar = $this->device('Bar', $this->feuerwehr);
        $this->paidOrder([[$this->bier, 2], [$this->schnitzel, 1]], $bar);

        $closing = app(DailyClosingService::class)->close(today());

        $this->assertSame(2, $closing->snapshot['version']);
        $this->assertTrue(ClosingSnapshot::hasClubs($closing->snapshot));
        $this->assertEquals(12.0, $closing->snapshot['clubs']['transfers'][0]['amount']);

        $musik = ClosingSnapshot::forClub($closing->snapshot, $this->musik);

        $this->assertEquals(12.0, $musik['summary']['paid_amount']);
        $this->assertEquals(0.0, $musik['summary']['cash_amount'], 'Musik hat nichts selbst kassiert');
        $this->assertSame([], $musik['payments']);
        $this->assertCount(1, $musik['orders'][0]['items']);
        $this->assertSame('Schnitzel', $musik['orders'][0]['items'][0]['product_name']);

        $pdf = app(DailyClosingPdf::class);
        $this->assertStringStartsWith('%PDF', $pdf->render($closing));
        $this->assertSame(
            'tagesabschluss-'.today()->format('Y-m-d').'-musikverein.pdf',
            $pdf->filename($closing, $this->musik)
        );
    }

    public function test_single_club_installation_shows_no_club_ui(): void
    {
        $this->musik->categories()->update(['club_id' => null]);
        $this->musik->delete();

        $this->assertFalse(Club::isMulti());

        $this->paidOrder([[$this->bier, 1]], $this->device('Kassa'));

        $closing = app(DailyClosingService::class)->close(today());

        $this->assertFalse(ClosingSnapshot::hasClubs($closing->snapshot));
        $this->assertSame([], $closing->snapshot['clubs']['transfers']);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(DailySummary::class)
            ->assertDontSee('Je Verein')
            ->assertDontSee('Alle Vereine');
    }

    /*
    |--------------------------------------------------------------------------
    | SumUp je Verein
    |--------------------------------------------------------------------------
    */

    public function test_other_club_never_inherits_merchant_account(): void
    {
        (new FakeSumUp)->install();

        $settings = app(SumUpSettings::class)->forClub($this->musik);

        $this->assertSame('', $settings->get('merchant_code'));
        $this->assertSame('', $settings->get('api_key'));
        $this->assertNull($settings->source('api_key'));

        // App-Daten gelten für alle Vereine
        $this->assertSame('aff_test', $settings->get('affiliate_key'));
        $this->assertSame('default', $settings->source('affiliate_key'));

        $settings->update(['merchant_code' => 'MOTHER', 'api_key' => 'sup_sk_other']);

        $this->assertSame('MOTHER', app(SumUpSettings::class)->forClub($this->musik)->get('merchant_code'));
        $this->assertSame('MTEST', app(SumUpSettings::class)->get('merchant_code'), 'Standardverein unverändert');
    }

    public function test_self_order_pays_into_account_of_table_club(): void
    {
        $fake = (new FakeSumUp)->install();
        config(['self_order.base_url' => 'https://kassa.example.com']);

        app(SumUpSettings::class)->forClub($this->musik)
            ->update(['merchant_code' => 'MOTHER', 'api_key' => 'sup_sk_other']);

        $table = Table::create(['number' => '7', 'club_id' => $this->musik->id]);
        $session = TableOrderSession::create(['table_id' => $table->id, 'token_hash' => hash('sha256', 't'), 'active' => true]);

        $selfOrder = SelfOrder::create([
            'table_order_session_id' => $session->id,
            'table_id' => $table->id,
            'status' => SelfOrder::STATUS_AWAITING_PAYMENT,
            'amount' => 5,
            'currency' => 'EUR',
            'expires_at' => now()->addMinutes(15),
        ]);

        SelfOrderItem::create([
            'self_order_id' => $selfOrder->id, 'product_id' => $this->bier->id,
            'name' => 'Bier', 'quantity' => 1, 'unit_price' => 5,
        ]);

        app(SelfOrderPaymentService::class)->createCheckout($selfOrder);

        $this->assertSame('MOTHER', $fake->hostedCheckouts['chk_1']['merchant_code']);
        $this->assertSame('sup_sk_other', $fake->hostedCheckouts['chk_1']['api_key']);
        $this->assertSame($this->musik->id, $selfOrder->fresh()->club_id);

        $fake->payHostedCheckout('chk_1');
        app(SelfOrderPaymentService::class)->sync($selfOrder->fresh());

        $payment = Payment::sole();
        $this->assertSame($this->musik->id, $payment->club_id);
        $this->assertSame($payment->id, OrderItem::sole()->payment_id);
    }

    public function test_tap_to_pay_token_comes_from_club_of_device(): void
    {
        (new FakeSumUp)->install();

        $this->device('Musik-Handy', $this->musik);

        SumUpConnection::create([
            'merchant_code' => 'MTEST',
            'access_token' => 'at_feuerwehr',
            'refresh_token' => 'rt',
            'access_token_expires_at' => now()->addHour(),
        ]);

        // Musikverein noch nicht verbunden: kein Token der Feuerwehr!
        $this->withToken('token-Musik-Handy')
            ->postJson('/api/sumup/tap-to-pay/credentials')
            ->assertStatus(503);

        SumUpConnection::create([
            'club_id' => $this->musik->id,
            'merchant_code' => 'MOTHER',
            'access_token' => 'at_musik',
            'refresh_token' => 'rt',
            'access_token_expires_at' => now()->addHour(),
        ]);

        $this->withToken('token-Musik-Handy')
            ->postJson('/api/sumup/tap-to-pay/credentials')
            ->assertOk()
            ->assertJson(['access_token' => 'at_musik', 'merchant_code' => 'MOTHER', 'affiliate_key' => 'aff_test']);
    }

    /*
    |--------------------------------------------------------------------------
    | Vereins-Admins und Vereins-Benutzer
    |--------------------------------------------------------------------------
    */

    public function test_club_admin_manages_only_own_club(): void
    {
        (new FakeSumUp)->install();

        $clubAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $this->musik->id]);

        $this->assertFalse($clubAdmin->isAdmin());
        $this->assertTrue($clubAdmin->isClubAdmin());

        $this->actingAs($clubAdmin);

        $this->get(route('admin.devices'))->assertForbidden();
        $this->get(route('admin.users'))->assertForbidden();
        $this->get(route('admin.clubs'))->assertOk()->assertSee('Musikverein');
        Livewire::test(Clubs::class)->assertViewHas('clubs', fn ($clubs) => $clubs->pluck('id')->all() === [$this->musik->id]);
        $this->get(route('admin.card-readers', ['club' => $this->feuerwehr->id]))->assertOk();

        // Auch mit fremder Vereins-ID nur der eigene Verein
        Livewire::withQueryParams(['club' => $this->feuerwehr->id])
            ->test(CardReaders::class)
            ->set('credentials.merchant_code', 'MOTHER')
            ->set('credentials.api_key', 'sup_sk_other')
            ->call('saveCredentials')
            ->assertHasNoErrors();

        $this->assertSame('MOTHER', app(SumUpSettings::class)->forClub($this->musik)->get('merchant_code'));
        $this->assertSame('MTEST', app(SumUpSettings::class)->get('merchant_code'));

        Livewire::test(Clubs::class)->call('edit', $this->feuerwehr->id)->assertForbidden();
        Livewire::test(Clubs::class)->call('create')->assertForbidden();
    }

    public function test_club_user_sees_only_own_club_and_cannot_close_day(): void
    {
        $bar = $this->device('Bar', $this->feuerwehr);
        $this->paidOrder([[$this->bier, 2], [$this->schnitzel, 1]], $bar);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF, 'club_id' => $this->musik->id]));

        $component = Livewire::test(DailySummary::class)
            ->assertSee('Nur')
            ->assertSeeText('Feuerwehr zahlt an Musikverein');

        $summary = $component->instance()->summary;
        $this->assertEquals(12.0, $summary['paid_amount']);
        $this->assertEquals(12.0, $summary['payable_amount']);
        $this->assertEquals(0.0, $summary['cash_amount']);

        $component->call('closeDay')->assertHasErrors('dailyClosing');
        $this->assertSame(0, DailyClosing::query()->count());
    }

    public function test_last_global_admin_cannot_become_club_admin(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin);

        // Anderer Admin wird Vereins-Admin: erlaubt, es bleibt einer.
        Livewire::test(Users::class)
            ->call('edit', $other->id)
            ->set('clubId', (string) $this->musik->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($other->fresh()->isClubAdmin());

        // Sich selbst einem Verein zuordnen: nicht erlaubt.
        Livewire::test(Users::class)
            ->call('edit', $admin->id)
            ->set('clubId', (string) $this->musik->id)
            ->call('save')
            ->assertHasErrors('role');

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    /*
    |--------------------------------------------------------------------------
    | Vereine verwalten
    |--------------------------------------------------------------------------
    */

    public function test_admin_creates_and_deletes_clubs_safely(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(Clubs::class)
            ->call('create')
            ->set('name', 'Sportverein')
            ->set('email', 'a@sport.test, b@sport.test')
            ->call('save')
            ->assertHasNoErrors();

        $sport = Club::query()->where('name', 'Sportverein')->sole();
        $this->assertSame('a@sport.test, b@sport.test', $sport->email);

        Livewire::test(Clubs::class)
            ->call('delete', $this->feuerwehr->id)
            ->assertHasErrors('delete');

        // Musikverein hat eine Kategorie
        Livewire::test(Clubs::class)
            ->call('delete', $this->musik->id)
            ->assertHasErrors('delete');

        Livewire::test(Clubs::class)
            ->call('delete', $sport->id)
            ->assertHasNoErrors();

        $this->assertNull(Club::query()->find($sport->id));
    }
    public function test_pages_render_with_several_clubs(): void
    {
        $bar = $this->device('Bar', $this->feuerwehr);
        $this->paidOrder([[$this->bier, 1], [$this->schnitzel, 1]], $bar);
        $closing = app(DailyClosingService::class)->close(today());

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        foreach (['admin.dashboard', 'admin.settings', 'admin.tables', 'admin.devices', 'admin.product-categories', 'admin.product-reports', 'admin.users', 'admin.clubs', 'admin.daily-closings'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('admin.devices'))->assertSee('Kassiert für');
        $this->get(route('admin.settings'))->assertSee('Kassierender Verein (Online-Zahlung)');
        $this->get(route('admin.daily-closings.show', $closing))->assertOk()->assertSee('Je Verein')->assertSee('Nur Musikverein');
        $this->get(route('admin.card-readers', ['club' => $this->musik->id]))->assertOk()->assertSee('nie vom Standardverein');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF, 'club_id' => $this->musik->id]));

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Umsätze für');
        $this->get(route('admin.daily-closings'))->assertOk()->assertSee('Beträge für');
        $this->get(route('admin.daily-closings.show', $closing))->assertOk()->assertSee('Eingeschränkt auf');
        $this->get(route('admin.product-reports'))->assertOk();
    }
    /*
    |--------------------------------------------------------------------------
    | Abwechselnde Veranstaltungen: aktive Vereine
    |--------------------------------------------------------------------------
    */

    public function test_only_articles_of_active_clubs_are_on_sale(): void
    {
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);

        // Gruppe nur mit Kategorien der Feuerwehr
        $drinks = ProductGroup::create(['name' => 'Getränke', 'sort_order' => -1]);
        $wine = ProductCategory::create(['product_group_id' => $drinks->id, 'name' => 'Wein']);
        Product::create([
            'name' => 'Veltliner', 'price' => 4, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $wine->id,
        ]);

        $this->feuerwehr->update(['is_active' => false]);

        $posTable = Table::create(['number' => '1']);

        $pos = Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device('Kassa')->fingerprint])
            ->test(PosIndex::class)
            ->call('selectTable', $posTable->id)
            ->assertSee('Schnitzel')
            ->assertDontSee('Bier')
            ->assertDontSee('Getränke');

        $pos->call('addProduct', $this->bier->id)->assertSet('cart', []);

        $table = Table::create(['number' => '9', 'self_order_enabled' => true]);
        $session = TableOrderSession::create([
            'table_id' => $table->id, 'token_hash' => hash('sha256', 'x'), 'token' => 'x', 'active' => true,
        ]);

        Livewire::test(SelfOrderIndex::class, ['tableSession' => $session])
            ->assertSee('Schnitzel')
            ->assertDontSee('Veltliner')
            ->call('addProduct', $this->bier->id)
            ->assertSet('cart', [])
            ->call('addProduct', $this->schnitzel->id)
            ->assertSet("cart.{$this->schnitzel->id}.quantity", 1);

        // Beide aktiv: alles wie bisher
        $this->feuerwehr->update(['is_active' => true]);

        Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device('Kassa 2')->fingerprint])
            ->test(PosIndex::class)
            ->call('selectTable', $posTable->id)
            ->assertSee('Getränke')
            ->assertSee('Veltliner');
    }

    public function test_single_active_club_collects_on_every_device(): void
    {
        $fake = (new FakeSumUp)->install();
        config(['self_order.base_url' => 'https://kassa.example.com']);

        $this->feuerwehr->update(['is_active' => false]);
        $this->assertTrue(Club::single()->is($this->musik));

        // Gerät ist fest der Feuerwehr zugeordnet, heute kassiert der Musikverein.
        $device = $this->device('Feuerwehr-Kassa', $this->feuerwehr);

        $payment = $this->paidOrder([[$this->schnitzel, 1]], $device);
        $this->assertSame($this->musik->id, $payment->club_id);

        // Tap to Pay holt den Token des Musikvereins
        SumUpConnection::create([
            'club_id' => $this->musik->id,
            'merchant_code' => 'MOTHER',
            'access_token' => 'at_musik',
            'refresh_token' => 'rt',
            'access_token_expires_at' => now()->addHour(),
        ]);

        $this->withToken('token-Feuerwehr-Kassa')
            ->postJson('/api/sumup/tap-to-pay/credentials')
            ->assertOk()
            ->assertJson(['access_token' => 'at_musik']);

        // Terminal: das des Musikvereins, obwohl auch eines der Feuerwehr zugeordnet ist
        CardReader::create(['sumup_reader_id' => 'rdr_ff', 'name' => 'FF', 'device_id' => $device->id]);
        CardReader::create(['sumup_reader_id' => 'rdr_mv', 'name' => 'MV', 'device_id' => $device->id, 'club_id' => $this->musik->id]);

        $this->assertSame('rdr_mv', CardReader::forDevice($device)->sumup_reader_id);

        // Self Order an einem Tisch ohne eigenen Verein
        app(SumUpSettings::class)->forClub($this->musik)
            ->update(['merchant_code' => 'MOTHER', 'api_key' => 'sup_sk_other']);

        $table = Table::create(['number' => '5']);
        $session = TableOrderSession::create(['table_id' => $table->id, 'token_hash' => hash('sha256', 'y'), 'active' => true]);
        $selfOrder = SelfOrder::create([
            'table_order_session_id' => $session->id, 'table_id' => $table->id,
            'status' => SelfOrder::STATUS_AWAITING_PAYMENT, 'amount' => 12, 'currency' => 'EUR',
            'expires_at' => now()->addMinutes(15),
        ]);
        SelfOrderItem::create([
            'self_order_id' => $selfOrder->id, 'product_id' => $this->schnitzel->id,
            'name' => 'Schnitzel', 'quantity' => 1, 'unit_price' => 12,
        ]);

        app(SelfOrderPaymentService::class)->createCheckout($selfOrder);
        $this->assertSame('MOTHER', $fake->hostedCheckouts['chk_1']['merchant_code']);

        // Gemeinsame Veranstaltung: wieder das Terminal der Feuerwehr (Verein des Geräts)
        $this->feuerwehr->update(['is_active' => true]);
        $this->assertSame('rdr_ff', CardReader::forDevice($device->fresh())->sumup_reader_id);
    }

    public function test_last_active_club_cannot_be_paused(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(Clubs::class)
            ->call('toggleActive', $this->musik->id)
            ->assertHasNoErrors()
            ->assertSee('Eigene Veranstaltung: Feuerwehr')
            ->call('toggleActive', $this->feuerwehr->id)
            ->assertHasErrors('delete');

        $this->assertTrue($this->feuerwehr->fresh()->is_active);
        $this->assertFalse($this->musik->fresh()->is_active);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $this->musik->id]));

        Livewire::test(Clubs::class)->call('toggleActive', $this->musik->id)->assertForbidden();
    }

    public function test_club_admin_prepares_own_menu(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $this->musik->id]));

        $shared = ProductGroup::query()->sole();

        $this->get(route('admin.products'))->assertOk()->assertSee('Schnitzel')->assertDontSee('Bier');
        $this->get(route('admin.product-categories'))->assertOk()->assertSee('Küche')->assertDontSee('Bar');

        // Fremde Produkte und Kategorien sind tabu
        $this->assertThrows(fn () => Livewire::test(Products::class)->call('edit', $this->bier->id), ModelNotFoundException::class);
        $this->assertThrows(fn () => Livewire::test(Categories::class)->call('delete', $this->bier->product_category_id), ModelNotFoundException::class);
        $this->assertNotNull($this->bier->category->fresh());
        Livewire::test(Groups::class)->call('edit', $shared->id)->assertForbidden();

        // Eigene Gruppe und Kategorie in der eigenen bzw. gemeinsamen Gruppe
        Livewire::test(Groups::class)->set('name', 'Mehlspeisen')->call('save')->assertHasNoErrors();
        $own = ProductGroup::query()->where('name', 'Mehlspeisen')->sole();
        $this->assertSame($this->musik->id, $own->club_id);

        Livewire::test(Categories::class)
            ->set('name', 'Kuchen')
            ->set('product_group_id', $own->id)
            ->set('tax_rate', '10')
            ->set('club_id', null) // wird ignoriert
            ->call('save')
            ->assertHasNoErrors();

        $kuchen = ProductCategory::query()->where('name', 'Kuchen')->sole();
        $this->assertSame($this->musik->id, $kuchen->club_id);

        Livewire::test(Products::class)
            ->set('name', 'Sachertorte')
            ->set('product_category_id', $kuchen->id)
            ->set('price', '4.5')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(Products::class)
            ->set('name', 'Schmuggel')
            ->set('product_category_id', $this->bier->product_category_id)
            ->set('price', '1')
            ->call('save')
            ->assertHasErrors('product_category_id');

        // Feuerwehr-Gruppe wäre für den Musikverein nicht verwendbar
        $ffGroup = ProductGroup::create(['name' => 'FF intern', 'club_id' => $this->feuerwehr->id]);

        Livewire::test(Categories::class)
            ->set('name', 'X')
            ->set('product_group_id', $ffGroup->id)
            ->call('save')
            ->assertHasErrors('product_group_id');

        $this->get(route('admin.devices'))->assertForbidden();
    }
}
