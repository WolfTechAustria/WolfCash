<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Admin\Setup\Steps;
use App\Livewire\Admin\Setup\Wizard;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\PrintOutput;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Printing\PrintOutputRenderer;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PrinterTestService;
use App\Services\PrintService;
use App\Services\SetupProgress;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Einrichtungs-Assistent auf der Übersicht.
 */
class SetupWizardTest extends TestCase
{
    use RefreshDatabase;

    private function login(?Club $club = null, string $role = User::ROLE_ADMIN): User
    {
        $user = User::factory()->create(['role' => $role, 'club_id' => $club?->id]);
        $this->actingAs($user);

        return $user;
    }

    private function musikverein(array $attributes = []): Club
    {
        return Club::create(['name' => 'Musikverein', 'short_name' => 'MV', ...$attributes]);
    }

    /** @return array<string, string> */
    private function states(User $user): array
    {
        return app(SetupProgress::class)->states($user);
    }

    private function assertNotFound(\Closure $call): void
    {
        try {
            $call();
            $this->fail('Fremder Eintrag war erreichbar.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    private function device(string $name, DeviceStatus $status = DeviceStatus::Pending, ?int $clubId = null): Device
    {
        return Device::create([
            'name' => $name, 'fingerprint' => md5($name), 'platform' => 'android',
            'status' => $status, 'club_id' => $clubId,
        ]);
    }

    public function test_an_empty_system_is_set_up_from_the_first_to_the_last_step(): void
    {
        $admin = $this->login();

        $this->get(route('dashboard'))->assertOk()->assertSee('Einrichtung: 0 von 8 erledigt');

        $wizard = Livewire::test(Wizard::class)->call('show')->assertSet('step', SetupProgress::RECEIPT);

        Livewire::test(Steps\ReceiptHeader::class)
            ->set('title', ' FF Musterdorf ')->set('intro', 'Zeltfest')
            ->call('next')->assertHasNoErrors()->assertDispatched('setup-advance');
        $this->assertSame('FF Musterdorf', Setting::receiptTitle());
        $this->assertSame('Zeltfest', Setting::receiptIntro());

        Livewire::test(Steps\FeatureSwitches::class)
            ->set('values.'.Setting::CARD_PAYMENT_ENABLED, false)
            ->set('features.'.Features::HELPERS, false)
            ->call('next')->assertHasNoErrors();
        $this->assertFalse(Setting::cardPaymentEnabled());
        $this->assertFalse(Features::enabled(Features::HELPERS));
        $this->assertTrue(Setting::discountsEnabled());

        Livewire::test(Steps\Printers::class)
            ->set('name', 'Schankdrucker')->set('ip', '192.168.1.50')
            ->call('next')->assertHasNoErrors();
        $printer = Printer::query()->sole();
        $this->assertSame('192.168.1.50', $printer->ip_address);

        Livewire::test(Steps\Printing::class)
            ->assertSet('receiptPrinterId', $printer->id)
            ->set('reprint', false)
            ->call('next')->assertHasNoErrors();
        $this->assertSame($printer->id, Setting::receiptPrinterId());
        $this->assertFalse(Setting::receiptReprintingEnabled());

        Livewire::test(Steps\Stations::class)->call('suggest', 'Schank')->call('next')->assertHasNoErrors();
        $station = ProductionStation::query()->sole();

        Livewire::test(Steps\Menu::class)
            ->assertSet('groupId', '')
            ->set('groupName', 'Getränke')->set('categoryName', 'Bier')->set('taxRate', '20')
            ->assertSet('stationId', (string) $station->id)->assertSet('printerId', (string) $printer->id)
            ->set('rows.0', ['name' => 'Zwickl', 'price' => '4,50'])
            ->set('rows.2', ['name' => 'Radler', 'price' => '4.20'])
            ->call('next')->assertHasNoErrors()->assertDispatched('setup-advance');
        $category = ProductCategory::query()->sole();
        $this->assertSame([$station->id, $printer->id], [$category->production_station_id, $category->printer_id]);
        $this->assertSame(['Zwickl' => 4.5, 'Radler' => 4.2], Product::query()->orderBy('sort_order')->pluck('price', 'name')->map(fn ($price) => (float) $price)->all());

        Livewire::test(Steps\Tables::class)->set('from', '1')->set('to', '20')->set('register', 'Bonkassa')->call('next')->assertHasNoErrors();
        $this->assertSame(21, Table::query()->count());

        $this->assertSame(SetupProgress::DEVICES, app(SetupProgress::class)->firstOpen($admin));
        $device = $this->device('Handy');
        Livewire::test(Steps\Devices::class)->assertSee('Handy')->call('approve', $device->id)->assertSee('Freigegeben');
        $this->assertSame(DeviceStatus::Approved, $device->fresh()->status);

        $this->assertSame(['done'], array_values(array_unique($this->states($admin))));
        $wizard->call('show')->assertSet('step', SetupProgress::FINISH)->assertSee('Alles eingerichtet')
            ->assertDontSee('von 8 erledigt');

        // danach wirklich bonieren und kassieren
        $product = Product::query()->where('name', 'Zwickl')->sole();
        $order = app(OrderService::class)->createOrder(
            Table::query()->where('number', '7')->sole()->id,
            [['id' => $product->id, 'quantity' => 2, 'price' => 4.5]],
            app(PrintService::class),
        );
        $bon = PrintJob::query()->where('type', PrintJob::TYPE_PRODUCTION)->sole();
        $this->assertSame([$printer->id, $station->id], [$bon->printer_id, $bon->production_station_id]);

        app(PaymentService::class)->payRemaining($order, Payment::CASH);
        $receipt = app(PrintOutputRenderer::class)->render(PrintOutput::query()->where('type', PrintOutput::TYPE_RECEIPT)->sole());
        $this->assertSame('FF Musterdorf', $receipt->title);
        $this->assertContains('Zeltfest', $receipt->headerLines);
    }

    public function test_navigation_moves_step_by_step_and_stays_within_bounds(): void
    {
        $this->login();

        Livewire::test(Wizard::class)->call('show')
            ->dispatch('setup-back')->assertSet('step', SetupProgress::RECEIPT)
            ->dispatch('setup-advance')->assertSet('step', SetupProgress::FEATURES)
            ->call('goTo', SetupProgress::FINISH)->assertSee('Fast fertig')
            ->dispatch('setup-advance')->assertSet('step', SetupProgress::FINISH)
            ->dispatch('setup-close')->assertSet('open', false);
    }

    #[DataProvider('adminSteps')]
    public function test_every_step_renders(string $step): void
    {
        $this->login();
        $this->musikverein();

        Livewire::test(Wizard::class)->call('show')->call('goTo', $step)->assertOk();
    }

    public static function adminSteps(): array
    {
        return array_map(fn (string $step) => [$step], [
            'belegkopf', 'funktionen', 'drucker', 'druck', 'arbeitsplaetze', 'speisekarte', 'tische', 'geraete', 'fertig',
        ]);
    }

    public function test_invalid_input_keeps_the_step_open(): void
    {
        $this->login();

        Livewire::test(Steps\ReceiptHeader::class)->set('title', str_repeat('x', 33))
            ->call('next')->assertHasErrors('title')->assertNotDispatched('setup-advance');
        Livewire::test(Steps\Printers::class)->set('name', 'Küche')
            ->call('next')->assertHasErrors('ip')->assertNotDispatched('setup-advance');
        Livewire::test(Steps\Menu::class)->set('groupName', 'Speisen')->set('categoryName', 'Grill')
            ->call('next')->assertHasErrors('taxRate')->assertNotDispatched('setup-advance');
        Livewire::test(Steps\Tables::class)->set('from', '5')->set('to', '1')
            ->call('next')->assertHasErrors('to')->assertNotDispatched('setup-advance');
        Livewire::test(Steps\Tables::class)->set('from', '1')->set('to', '201')->call('next')->assertHasErrors('to');

        $this->assertSame(0, Printer::query()->count() + ProductGroup::query()->count() + Table::query()->count());
    }

    public function test_a_failing_product_row_does_not_create_the_others(): void
    {
        $this->login();
        $group = ProductGroup::create(['name' => 'Getränke']);
        ProductCategory::create(['name' => 'Bier', 'product_group_id' => $group->id, 'tax_rate' => 20]);

        Livewire::test(Steps\Menu::class)
            ->set('rows.0', ['name' => 'Zwickl', 'price' => '4,50'])
            ->set('rows.1', ['name' => 'Radler', 'price' => ''])
            ->call('next')->assertHasErrors('rows.1.price')->assertHasNoErrors('rows.0.price')
            ->assertNotDispatched('setup-advance');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_steps_can_be_marked_as_not_needed(): void
    {
        $admin = $this->login();

        Livewire::test(Steps\Printers::class)->assertSee('Nicht benötigt')->call('skip')->assertDispatched('setup-advance');
        $this->assertSame(SetupProgress::SKIPPED, $this->states($admin)[SetupProgress::PRINTERS]);

        // „Weiter“ ohne Eingabe ändert daran nichts, ein Drucker schon
        Livewire::test(Steps\Printers::class)->call('next');
        $this->assertSame(SetupProgress::SKIPPED, $this->states($admin)[SetupProgress::PRINTERS]);
        Printer::create(['name' => 'Schank', 'ip_address' => '192.168.1.5', 'port' => 9100, 'is_active' => true]);
        $this->assertSame(SetupProgress::DONE, $this->states($admin)[SetupProgress::PRINTERS]);
    }

    public function test_the_menu_step_shows_and_completes_missing_details(): void
    {
        $admin = $this->login();
        $station = ProductionStation::create(['name' => 'Schank']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['name' => 'Bier', 'product_group_id' => $group->id]);
        $product = Product::create(['name' => 'Zwickl', 'price' => 4, 'product_category_id' => $category->id, 'available_quantity' => -1, 'is_active' => true, 'print_mode' => 'grouped']);
        $state = fn () => $this->states($admin)[SetupProgress::MENU];

        $this->assertSame(SetupProgress::OPEN, $state());
        $step = Livewire::test(Steps\Menu::class)->assertSee('Hier fehlt noch etwas')
            ->call('complete', $category->id, 'tax_rate', '20');
        $this->assertSame(SetupProgress::OPEN, $state());

        // nur Artikel ohne Bon: kein Arbeitsplatz nötig
        $product->update(['print_mode' => Product::PRINT_NONE]);
        $this->assertSame(SetupProgress::DONE, $state());
        $product->update(['print_mode' => Product::PRINT_GROUPED]);

        $step->call('complete', $category->id, 'production_station_id', (string) $station->id)->assertDontSee('Hier fehlt noch etwas');
        $this->assertSame(SetupProgress::DONE, $state());
    }

    public function test_existing_tables_stay_unchanged(): void
    {
        $this->login();
        Table::create(['number' => '2', 'name' => 'Stammtisch', 'status' => 'free']);
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);

        Livewire::test(Steps\Tables::class)->set('from', '1')->set('to', '3')->call('addTables')->assertSee('2 Tische angelegt. 1 gab es schon.');

        $this->assertSame(['1', '2', '3'], Table::query()->orderBy('number')->pluck('number')->all());
        $this->assertSame('Stammtisch', Table::query()->where('number', '2')->value('name'));
        $this->assertSame(3, DB::table('table_order_sessions')->count());
    }

    public function test_a_test_print_asks_for_the_result_and_shows_errors(): void
    {
        $this->login();
        $printer = Printer::create(['name' => 'Schank', 'ip_address' => '192.168.1.5', 'port' => 9100, 'is_active' => true]);

        $this->mock(PrinterTestService::class)->shouldReceive('printTest')->once();
        Livewire::test(Steps\Printers::class)->call('test', $printer->id)->assertSee('Kam der Bon heraus?')
            ->set('testArrived', false)->assertSee('192.168.1.5')->assertSee('im selben Netz');

        $this->mock(PrinterTestService::class)->shouldReceive('printTest')->andThrow(new RuntimeException('Drucker nicht erreichbar'));
        Livewire::test(Steps\Printers::class)->call('test', $printer->id)->assertSee('Drucker nicht erreichbar');
    }

    public function test_the_hint_can_be_hidden_and_returns_after_a_settings_reset(): void
    {
        $admin = $this->login();

        Livewire::test(Wizard::class)->assertSee('von 8 erledigt')->call('hide')->assertDontSee('von 8 erledigt');
        $this->get(route('dashboard'))->assertSee('setup-open', false)->assertDontSee('von 8 erledigt');

        $this->assertContains(Setting::SETUP_PROGRESS, Setting::keys());
        app(\App\Services\SystemResetService::class)->reset([\App\Services\SystemResetService::CATEGORY_SETTINGS]);
        Livewire::test(Wizard::class)->assertSee('von 8 erledigt');
    }

    public function test_the_hint_stays_off_where_the_register_is_already_in_use(): void
    {
        $mv = $this->musikverein();
        $migration = require database_path('migrations/2027_01_02_110000_hide_setup_hint_on_running_systems.php');

        $migration->up();
        $this->assertSame(0, Setting::query()->where('key', Setting::SETUP_PROGRESS)->count());

        $table = Table::create(['number' => '1', 'status' => 'free']);
        $order = \App\Models\Order::create(['table_id' => $table->id, 'status' => 'paid']);
        \App\Models\Payment::create(['order_id' => $order->id, 'amount' => 5, 'payment_method' => 'cash']);
        $migration->up();

        $this->login();
        Livewire::test(Wizard::class)->assertDontSee('von 8 erledigt');
        $this->login($mv);
        Livewire::test(Wizard::class)->assertDontSee('von 3 erledigt');
    }

    public function test_club_admins_set_up_only_their_own_club(): void
    {
        $mv = $this->musikverein();
        Setting::putValue(Setting::RECEIPT_TITLE, 'FF Musterdorf');
        $shared = ProductGroup::create(['name' => 'Getränke']);
        $foreign = ProductCategory::create(['name' => 'FF-Bier', 'product_group_id' => $shared->id]);
        $this->device('FF-Handy', DeviceStatus::Approved);
        $user = $this->login($mv);

        $this->get(route('dashboard'))->assertOk()->assertSee('Einrichtung: 0 von 3 erledigt');
        $this->assertSame(['belegkopf', 'speisekarte', 'geraete'], array_keys($this->states($user)));

        Livewire::test(Steps\ReceiptHeader::class)->assertSet('title', '')->assertDontSee('Bilddatei')
            ->set('title', 'MV Musterdorf')->call('next')->assertHasNoErrors();
        $this->assertSame('MV Musterdorf', $mv->fresh()->receipt_title);
        $this->assertSame('FF Musterdorf', Setting::receiptTitle());

        $menu = Livewire::test(Steps\Menu::class)->assertDontSee('FF-Bier')
            ->set('groupId', '')->set('groupName', 'Mehlspeisen')->set('categoryName', 'Kuchen')->set('taxRate', '10')
            ->call('addCategory')->assertHasNoErrors();
        $category = ProductCategory::query()->where('name', 'Kuchen')->sole();
        $this->assertSame($mv->id, $category->club_id);
        $this->assertSame($mv->id, $category->group->club_id);

        $menu->set('productCategoryId', (string) $foreign->id)->set('rows.0', ['name' => 'Torte', 'price' => '3'])
            ->call('addProducts')->assertHasErrors('productCategoryId');
        $this->assertNotFound(fn () => Livewire::test(Steps\Menu::class)->call('complete', $foreign->id, 'tax_rate', '20'));
        $this->assertNull($foreign->fresh()->tax_rate);

        $device = $this->device('MV-Handy');
        Livewire::test(Steps\Devices::class)->assertDontSee('FF-Handy')->call('approve', $device->id);
        $this->assertSame($mv->id, $device->fresh()->club_id);

        Livewire::test(Wizard::class)->call('show')->call('goTo', SetupProgress::PRINTERS)->assertStatus(404);
    }

    #[DataProvider('globalSteps')]
    public function test_club_admins_cannot_call_global_steps(string $component): void
    {
        $this->login($this->musikverein());

        Livewire::test($component)->assertStatus(403);
    }

    public static function globalSteps(): array
    {
        return [[Steps\FeatureSwitches::class], [Steps\Printers::class], [Steps\Printing::class], [Steps\Stations::class], [Steps\Tables::class]];
    }

    public function test_paused_clubs_cannot_approve_devices(): void
    {
        $mv = $this->musikverein(['is_active' => false]);
        $device = $this->device('Handy');
        $this->login($mv);

        $step = Livewire::test(Steps\Devices::class)->assertSee('gerade pausiert')->assertDontSee('Handy</span>', false);
        $this->assertNotFound(fn () => $step->call('approve', $device->id));
        $this->assertSame(DeviceStatus::Pending, $device->fresh()->status);
    }

    public function test_staff_neither_see_nor_open_the_wizard(): void
    {
        $this->login(role: User::ROLE_STAFF);

        $this->get(route('dashboard'))->assertOk()->assertDontSee('setup-open', false)->assertDontSee('erledigt');
        Livewire::test(Wizard::class)->assertStatus(403);
        Livewire::test(Steps\Devices::class)->assertStatus(403);
    }

    public function test_the_global_admin_edits_the_header_that_is_printed(): void
    {
        $this->login();
        Club::default()->update(['receipt_title' => 'Eigener Kopf']);

        Livewire::test(Steps\ReceiptHeader::class)->assertSet('title', 'Eigener Kopf')->set('title', 'Neuer Kopf')->call('next');
        $this->assertSame('Neuer Kopf', Club::default()->fresh()->receipt_title);
        $this->assertSame('', Setting::receiptTitle());

        // mehrere Vereine: der gemeinsame Kopf aus den Einstellungen
        $this->musikverein();
        Livewire::test(Steps\ReceiptHeader::class)->assertSet('title', '')->assertSee('ohne eigenen Belegkopf');
    }

    public function test_new_categories_belong_to_the_picked_club(): void
    {
        $this->login();
        $mv = $this->musikverein();

        Livewire::test(Steps\Menu::class)->call('pickMenuClub', $mv->id)
            ->set('groupName', 'Getränke')->set('categoryName', 'Wein')->set('taxRate', '20')->call('addCategory')->assertHasNoErrors();

        $this->assertSame($mv->id, ProductCategory::query()->sole()->club_id);
    }

    public function test_changed_settings_are_logged_once_and_only_when_changed(): void
    {
        $this->login();
        $logs = fn () => ActivityLog::query()->where('event', ActivityLog::SETTINGS_UPDATED)->count();

        Livewire::test(Steps\ReceiptHeader::class)->set('title', 'FF')->call('next');
        $this->assertSame(1, $logs());
        Livewire::test(Steps\ReceiptHeader::class)->call('next');
        $this->assertSame(1, $logs());
    }

    public function test_refreshing_the_dashboard_keeps_the_wizard_component(): void
    {
        $this->login();

        Livewire::test(Dashboard::class)->assertSeeLivewire(Wizard::class)->call('$refresh')->assertOk();
    }
}
