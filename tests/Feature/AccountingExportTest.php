<?php

namespace Tests\Feature;

use App\Livewire\Admin\AccountingExport\Index as ExportPage;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\Accounting\AccountingFile;
use App\Services\Accounting\AccountingPostings;
use App\Services\ClubSettlement;
use App\Support\AccountingConfig;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Buchhaltungs-Export für BMD und DATEV.
 */
class AccountingExportTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private Product $product;

    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-10 18:00:00');
        Setting::putValue(Features::settingKey(Features::ACCOUNTING), true);

        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar']);
        $this->product = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $category->id]);
        $this->table = Table::create(['number' => '7']);

        $this->club = Club::default();
        $this->configure();
    }

    /** @param  array<string, mixed>  $values */
    private function configure(string $format = AccountingConfig::BMD, array $values = [], ?Club $club = null): AccountingConfig
    {
        $defaults = AccountingConfig::defaults($format);

        ($club ?? $this->club)->update([
            'vat_liable' => true,
            'accounting' => [
                ...$defaults,
                'accounts' => [...$defaults['accounts'], 'deposit' => '3700', 'tips' => '3710', 'clearing' => '3720', 'revenue_none' => '4060'],
                'consultant' => '1001',
                'client' => '1',
                ...$values,
            ],
        ]);

        return AccountingConfig::for(($club ?? $this->club)->refresh());
    }

    /** @param  list<array{0: float, 1: float, 2?: bool, 3?: ?int}>  $lines  Betrag, Satz, Pfand, Verein */
    private function pay(array $lines, string $method = Payment::CASH, float $tip = 0, ?int $collector = null, array $extra = []): Payment
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_PAID]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'amount' => array_sum(array_column($lines, 0)),
            'tip_amount' => $tip,
            'payment_method' => $method,
            'club_id' => $collector,
            ...$extra,
        ]);

        foreach ($lines as $line) {
            $item = OrderItem::create([
                'order_id' => $order->id, 'product_id' => $this->product->id, 'quantity' => 1, 'price' => $line[0],
                'payment_id' => $payment->id, 'paid_at' => now(),
            ]);
            $item->forceFill(['tax_rate' => $line[1], 'is_deposit' => $line[2] ?? false, 'club_id' => $line[3] ?? null])->save();
        }

        return $payment;
    }

    private function close(): void
    {
        DailyClosing::create(['business_date' => today()->toDateString(), 'closed_at' => now(), 'snapshot' => []]);
    }

    /** @return array<string, mixed> */
    private function build(?Club $club = null): array
    {
        $club ??= $this->club;

        return app(AccountingPostings::class)->build($club, today()->startOfMonth(), today()->endOfMonth()->startOfDay(), AccountingConfig::for($club));
    }

    /** @return array<string, float> */
    private function amounts(array $report): array
    {
        return collect($report['postings'])
            ->mapWithKeys(fn (array $row) => [$row['account'].'>'.$row['contra'].'@'.($row['rate'] ?? '-') => $row['amount']])
            ->all();
    }

    public function test_day_is_grouped_by_method_and_rate(): void
    {
        $this->pay([[12, 20], [11, 10], [2, 20, true]]);
        $this->pay([[24, 20], [-4, 20, true]]);
        $this->pay([[6, 20]], Payment::CARD, tip: 1.5);
        $this->pay([[100, 20]], Payment::VOUCHER);
        $this->pay([[7, 20]], Payment::HELPER);
        $this->pay([[8, 10]], Payment::HOUSE);
        $training = $this->pay([[999, 20]]);
        $training->forceFill(['is_training' => true])->save();
        $this->close();

        $report = $this->build();

        $this->assertEquals([
            'cash>deposit@20' => -2.0,
            'cash>revenue_20@20' => 36.0,
            'cash>revenue_10@10' => 11.0,
            'card>tips@-' => 1.5,
            'card>revenue_20@20' => 6.0,
        ], $this->amounts($report));

        // Kassakonto bewegt sich um genau das eingenommene Bargeld
        $cash = Payment::query()->live()->where('payment_method', Payment::CASH)->sum('amount');
        $this->assertEqualsWithDelta((float) $cash, collect($report['postings'])->where('account', 'cash')->sum('amount'), 0.001);

        $this->assertEquals(['voucher' => 100.0, 'helper' => 7.0, 'house' => 8.0, 'cash_difference' => 0.0], $report['skipped']);
        $this->assertSame(0, $report['unassigned']);
    }

    public function test_open_days_are_reported_and_not_posted(): void
    {
        $this->pay([[12, 20]]);

        $report = $this->build();

        $this->assertSame([], $report['postings']);
        $this->assertSame(['2026-07-10'], $report['open_days']);
    }

    public function test_club_without_vat_posts_untaxed_revenue(): void
    {
        $this->pay([[12, 20], [2, 20, true]]);
        $this->close();
        $this->club->update(['vat_liable' => false]);

        $report = $this->build();

        $this->assertEquals(['cash>deposit@-' => 2.0, 'cash>revenue_none@-' => 12.0], $this->amounts($report));
        $this->assertSame(0.0, (float) collect($report['postings'])->sum('tax'));
    }

    public function test_two_clubs_post_through_clearing(): void
    {
        $other = Club::create(['name' => 'Musikverein', 'is_active' => true]);
        $this->configure(club: $other);

        // Standardverein kassiert, 10 € gehören dem Musikverein
        $payment = $this->pay([[12, 20], [10, 10, false, $other->id]]);
        $this->pay([[10, 10, false, $other->id]], Payment::HOUSE);
        $this->close();

        $this->assertEquals(['cash>clearing@-' => 10.0, 'cash>revenue_20@20' => 12.0], $this->amounts($this->build()));
        $this->assertEquals(['clearing>revenue_10@10' => 10.0], $this->amounts($this->build($other)));

        $settlement = app(ClubSettlement::class)->build(collect([$payment]));
        $this->assertSame(10.0, $settlement['transfers'][0]['amount']);
    }

    public function test_cash_difference_only_with_account(): void
    {
        $this->pay([[12, 20]]);
        CashCount::create([
            'business_date' => today()->toDateString(), 'holder_name' => 'Anna', 'opening_float' => 0, 'opened_at' => now(),
            'counted_at' => now(), 'cash_sales' => 12, 'expected_amount' => 12, 'counted_amount' => 10, 'difference' => -2,
        ]);
        $this->close();

        $this->assertSame(-2.0, $this->build()['skipped']['cash_difference']);

        $accounts = AccountingConfig::for($this->club)->values['accounts'];
        $this->configure(values: ['accounts' => [...$accounts, 'cash_difference' => '7690']]);

        $this->assertSame(-2.0, $this->amounts($this->build())['cash>cash_difference@-']);
    }

    public function test_bmd_file(): void
    {
        $this->pay([[120, 20], [-4, 20, true]]);
        $this->pay([[33, 10]], Payment::INVOICE, extra: ['invoice_recipient_name' => 'Müller; "Bau"']);
        $this->close();

        $content = AccountingFile::render(AccountingConfig::for($this->club), $this->build()['postings'], today(), today());

        $this->assertFalse(mb_check_encoding($content, 'UTF-8'));
        $lines = explode("\r\n", trim(mb_convert_encoding($content, 'UTF-8', 'Windows-1252')));

        $this->assertSame([
            'satzart;konto;gkonto;belegnr;belegdatum;buchdatum;buchsymbol;buchcode;prozent;steuercode;betrag;steuer;text;extbelegnr;gegenbuchkz;verbuchkz',
            '0;3700;2700;260710001;10.07.2026;10.07.2026;KA;2;20;1;3,33;0,67;Pfand bar;K20260710;E;A',
            '0;4000;2700;260710002;10.07.2026;10.07.2026;KA;2;20;1;-100,00;-20,00;Erlöse 20 % bar;K20260710;E;A',
            '0;4010;2000;260710003;10.07.2026;10.07.2026;KA;2;10;1;-30,00;-3,00;Erlöse 10 % Rechnung Müller Bau;K20260710;E;A',
        ], $lines);
    }

    public function test_datev_file(): void
    {
        $config = $this->configure(AccountingConfig::DATEV);
        $this->pay([[120, 20], [-4, 20, true]]);
        $this->close();

        $content = AccountingFile::render($config, $this->build()['postings'], Carbon::parse('2026-07-01'), Carbon::parse('2026-07-31'));
        $lines = explode("\r\n", trim(mb_convert_encoding($content, 'UTF-8', 'Windows-1252')));

        $header = str_getcsv($lines[0], ';', '"', '');
        $this->assertCount(31, $header);
        $this->assertSame(['EXTF', '700', '21', 'Buchungsstapel', '13'], array_slice($header, 0, 5));
        $this->assertMatchesRegularExpression('/^\d{17}$/', $header[5]);
        $this->assertSame(['1001', '1', '20260101', '4', '20260701', '20260731'], array_slice($header, 10, 6));
        $this->assertSame('0', $header[20]);

        $names = explode(';', $lines[1]);
        $this->assertCount(125, $names);
        $this->assertSame('Festschreibung', $names[113]);
        $this->assertSame('Abw. Skontokonto', $names[124]);

        // Pfandrückgabe im Haben der Kassa, Schlüssel nur ohne Automatikkonto
        $deposit = explode(';', $lines[2]);
        $this->assertCount(125, $deposit);
        $this->assertSame(['4,00', '"H"', '"EUR"', '', '', '', '2700', '3700', '"0003"', '1007', '"260710001"'], array_slice($deposit, 0, 11));
        $this->assertSame('0', $deposit[113]);

        $revenue = explode(';', $lines[3]);
        $this->assertSame(['120,00', '"S"', '"EUR"', '', '', '', '2700', '4000', '""', '1007', '"260710002"'], array_slice($revenue, 0, 11));
        $this->assertSame('"Erlöse 20 % bar"', $revenue[13]);
    }

    public function test_problems_block_export(): void
    {
        $this->pay([[12, 20], [2, 20, true]]);
        $this->close();
        $this->club->update(['accounting' => AccountingConfig::defaults(AccountingConfig::DATEV)]);

        $problems = AccountingFile::problems(AccountingConfig::for($this->club), $this->build()['postings'], Carbon::parse('2025-12-01'), Carbon::parse('2026-07-31'));

        $this->assertSame([
            'Konto fehlt: Pfand',
            'Beraternummer und Mandantennummer fehlen.',
            'Der Zeitraum liegt in zwei Wirtschaftsjahren. Bitte je Wirtschaftsjahr exportieren.',
        ], $problems);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(ExportPage::class)
            ->assertSee('Export noch nicht möglich')
            ->assertSee('Konto fehlt: Pfand')
            ->call('export')
            ->assertNoFileDownloaded();
    }

    public function test_page_saves_accounts_and_downloads(): void
    {
        $this->pay([[12, 20]]);
        $this->close();
        $this->club->update(['accounting' => null]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(ExportPage::class)
            ->assertSee('Format und Konten sind noch Vorschläge')
            ->call('edit')
            ->set('form.accounts.cash', '2710')
            ->set('form.format', 'datev')
            ->assertSet('form.accounts.revenue_10', '4100')
            ->assertSet('form.accounts.cash', '2710')
            ->call('save')
            ->assertHasErrors(['form.consultant', 'form.client'])
            ->set('form.consultant', '29098')
            ->set('form.client', '55003')
            ->set('form.accounts.tips', '37001')
            ->call('save')
            ->assertHasErrors(['form.accounts.tips'])
            ->set('form.accounts.tips', '3700')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', false)
            ->call('export')
            ->assertFileDownloaded('EXTF_Buchungsstapel_'.\Illuminate\Support\Str::slug($this->club->refresh()->label(), '_').'_20260701_20260731.csv')
            ->call('$refresh')
            ->assertSee('Letzte Exporte');

        $config = AccountingConfig::for($this->club->refresh());
        $this->assertSame('2710', $config->account('cash'));
        $this->assertSame('3', $config->taxCode(20.0));
    }

    public function test_access(): void
    {
        $other = Club::create(['name' => 'Musikverein', 'is_active' => true]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]))
            ->get(route('admin.accounting-export'))->assertForbidden();

        $clubAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $other->id]);

        Livewire::actingAs($clubAdmin)->test(ExportPage::class)
            ->set('club', (string) $this->club->id)
            ->call('edit')
            ->set('form.accounts.cash', '2799')
            ->call('save');

        $this->assertSame('2799', $other->refresh()->accounting['accounts']['cash']);
        $this->assertSame('2700', $this->club->refresh()->accounting['accounts']['cash']);

        $this->actingAs($clubAdmin)->get(route('admin.accounting-export'))->assertOk()->assertSee('Musikverein');

        Setting::putValue(Features::settingKey(Features::ACCOUNTING), false);
        $this->get(route('admin.accounting-export'))->assertForbidden();
    }
}
