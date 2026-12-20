<?php

namespace Tests\Feature;

use App\Livewire\Admin\Events\Index as Events;
use App\Livewire\Admin\Events\Show as EventShow;
use App\Mail\EventReportMail;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\ClubSettlement;
use App\Services\DailyClosingService;
use App\Services\EventReport;
use App\Services\EventReportPdf;
use App\Services\MailSettings;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Veranstaltungen: Gesamtauswertung über mehrere Tagesabschlüsse.
 */
class EventReportTest extends TestCase
{
    use RefreshDatabase;

    private Product $bier;

    private Product $wurst;

    private Table $table;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $group = ProductGroup::create(['name' => 'Fest']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Fest']);

        $this->bier = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $category->id]);
        $this->wurst = Product::create(['name' => 'Bratwurst', 'price' => 4, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $category->id]);

        $this->table = Table::create(['number' => '1']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Am angegebenen Tag verkaufen, bar kassieren und optional abschließen.
     */
    private function sellOn(string $date, array $lines, bool $close = true): void
    {
        Carbon::setTestNow(Carbon::parse($date.' 20:00:00'));

        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        foreach ($lines as [$product, $quantity]) {
            OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity, 'price' => $product->price]);
        }

        $order->recalculateTotal();
        app(PaymentService::class)->payRemaining($order->fresh(), 'cash');

        if ($close) {
            app(DailyClosingService::class)->close(today(), $this->admin->id);
        }
    }

    private function event(): Event
    {
        return Event::create(['name' => 'Zeltfest', 'starts_on' => '2026-12-11', 'ends_on' => '2026-12-14']);
    }

    public function test_report_sums_closed_days_and_flags_open_ones(): void
    {
        $this->sellOn('2026-12-10', [[$this->bier, 10]]); // vor der Veranstaltung
        $this->sellOn('2026-12-11', [[$this->bier, 2], [$this->wurst, 1]]);
        $this->sellOn('2026-12-12', [[$this->bier, 3]]);
        $this->sellOn('2026-12-13', [[$this->wurst, 2]], close: false);

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        $report = app(EventReport::class)->build($this->event());

        $this->assertSame(2, $report['closed_days']);
        $this->assertSame(1, $report['open_days']);
        $this->assertSame(['closed', 'closed', 'open', 'none'], array_column($report['days'], 'status'));
        $this->assertEquals(29.0, $report['summary']['paid_amount']);
        $this->assertEquals(29.0, $report['summary']['cash_amount']);
        $this->assertSame(2, $report['summary']['orders_total']);

        $products = collect($report['products'])->keyBy('name');
        $this->assertSame(5, $products['Bier']['quantity']);
        $this->assertEquals(25.0, $products['Bier']['amount']);
        $this->assertSame(1, $products['Bratwurst']['quantity']);
    }

    public function test_settlement_merge_nets_transfers_between_club_pairs(): void
    {
        $musik = Club::create(['name' => 'Musikverein']);
        $default = Club::defaultId();

        $row = fn (int $id, string $name, float $revenue, float $collected, float $owned) => [
            'id' => $id, 'name' => $name, 'revenue' => $revenue, 'cash' => $collected, 'card' => 0, 'invoice' => 0,
            'house' => 0, 'voucher' => 0, 'helper' => 0, 'deposit' => 0, 'collected' => $collected, 'owned' => $owned,
            'balance' => round($collected - $owned, 2),
        ];

        $merged = ClubSettlement::merge([
            [
                'clubs' => [$row($default, 'Feuerwehr', 20, 30, 20), $row($musik->id, 'Musikverein', 10, 0, 10)],
                'transfers' => [['from_id' => $default, 'from' => 'Feuerwehr', 'to_id' => $musik->id, 'to' => 'Musikverein', 'amount' => 10]],
            ],
            [
                'clubs' => [$row($default, 'Feuerwehr', 4, 0, 4), $row($musik->id, 'Musikverein', 6, 10, 6)],
                'transfers' => [['from_id' => $musik->id, 'from' => 'Musikverein', 'to_id' => $default, 'to' => 'Feuerwehr', 'amount' => 4]],
            ],
        ]);

        $rows = collect($merged['clubs'])->keyBy('id');
        $this->assertEquals(24.0, $rows[$default]['revenue']);
        $this->assertEquals(16.0, $rows[$musik->id]['revenue']);
        $this->assertEquals(6.0, $rows[$default]['balance']);

        $this->assertCount(1, $merged['transfers']);
        $this->assertSame($default, $merged['transfers'][0]['from_id']);
        $this->assertSame($musik->id, $merged['transfers'][0]['to_id']);
        $this->assertEquals(6.0, $merged['transfers'][0]['amount']);

        // Gleicht sich alles aus, gibt es keine Überweisung
        $even = ClubSettlement::merge([
            ['clubs' => [], 'transfers' => [['from_id' => $default, 'from' => 'A', 'to_id' => $musik->id, 'to' => 'B', 'amount' => 5]]],
            ['clubs' => [], 'transfers' => [['from_id' => $musik->id, 'from' => 'B', 'to_id' => $default, 'to' => 'A', 'amount' => 5]]],
        ]);
        $this->assertSame([], $even['transfers']);
    }

    public function test_admin_manages_events_and_opens_report(): void
    {
        $this->sellOn('2026-12-11', [[$this->bier, 2]]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));
        $this->actingAs($this->admin);

        $this->get(route('admin.events'))->assertOk()->assertSee('Veranstaltungen');

        Livewire::test(Events::class)
            ->call('create')
            ->set('name', 'Zeltfest')
            ->set('startsOn', '2026-12-11')
            ->set('endsOn', '2026-12-10')
            ->call('save')
            ->assertHasErrors('endsOn')
            ->set('endsOn', '2026-12-13')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('1 von 3 Tagen');

        $event = Event::sole();
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::EVENT_CHANGED)->count());

        $this->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('Zeltfest')
            ->assertSee('10,00 €')
            ->assertSee('kein Betrieb');

        Livewire::test(EventShow::class, ['event' => $event])
            ->call('downloadPdf')
            ->assertFileDownloaded('veranstaltung-zeltfest-2026-12-11.pdf');

        $this->assertStringStartsWith('%PDF', app(EventReportPdf::class)->render($event));
    }

    public function test_club_user_cannot_edit_and_sees_only_own_club(): void
    {
        $musik = Club::create(['name' => 'Musikverein']);
        $event = $this->event();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $musik->id]));

        Livewire::test(Events::class)
            ->assertDontSee('Veranstaltung anlegen')
            ->call('edit', $event->id)
            ->assertForbidden();

        Livewire::test(EventShow::class, ['event' => $event])
            ->assertSet('clubId', (string) $musik->id)
            ->assertSee('nur Musikverein');
    }

    public function test_report_is_sent_by_mail(): void
    {
        Mail::fake();
        app(MailSettings::class)->update([
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'kasse@example.test', 'from_address' => 'kasse@example.test',
            'from_name' => 'Fest', 'recipients' => 'kassier@example.test',
        ], 'geheim');

        $this->sellOn('2026-12-11', [[$this->bier, 2]]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));
        $event = $this->event();
        $this->actingAs($this->admin);

        Livewire::test(EventShow::class, ['event' => $event])
            ->assertSet('recipients', 'kassier@example.test')
            ->call('toggleMailForm')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Auswertung wurde an kassier@example.test gesendet.');

        Mail::assertSent(EventReportMail::class, fn (EventReportMail $mail) => $mail->event->is($event) && $mail->hasTo('kassier@example.test'));
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::EVENT_REPORT_SENT)->count());

        $mail = new EventReportMail($event);
        $mail->assertSeeInText('Veranstaltung „Zeltfest“')
            ->assertSeeInText('10,00 €')
            ->assertDontSeeInText('noch nicht abgeschlossen');
        $this->assertSame('veranstaltung-zeltfest-2026-12-11.pdf', $mail->attachments()[0]->as);
    }
}
