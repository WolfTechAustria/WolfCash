<?php

namespace Tests\Feature;

use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Admin\Rksv\Index as RksvPage;
use App\Models\CashRegister;
use App\Models\Club;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\PrintOutput;
use App\Models\Printer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\RksvReceipt;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Printing\PrintLine;
use App\Printing\PrintOutputRenderer;
use App\Services\OrderCancellationService;
use App\Services\PaymentService;
use App\Services\Rksv\ATrustSignatureDevice;
use App\Services\Rksv\Base64Url;
use App\Services\Rksv\DepExporter;
use App\Services\Rksv\Es256;
use App\Services\Rksv\RksvService;
use App\Services\Rksv\SignatureDeviceException;
use App\Services\Rksv\SimulatedSignatureDevice;
use App\Services\SystemResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use LogicException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * RKSV Phase B: Belegkette je Verein mit Signatur (simuliert).
 */
class RksvTest extends TestCase
{
    use RefreshDatabase;

    private Table $table;

    private Product $beer;

    private Product $schnitzel;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Alles']);
        $drinks = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke', 'tax_rate' => 20]);
        $food = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Speisen', 'tax_rate' => 10]);

        $this->beer = Product::create(['name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $drinks->id]);
        $this->schnitzel = Product::create(['name' => 'Schnitzel', 'price' => 11, 'available_quantity' => -1, 'is_active' => true, 'product_category_id' => $food->id]);
    }

    protected function tearDown(): void
    {
        SimulatedSignatureDevice::$failing = false;

        parent::tearDown();
    }

    private function order(): Order
    {
        $order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->beer->id, 'quantity' => 2, 'price' => 5]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->schnitzel->id, 'quantity' => 1, 'price' => 11]);

        return $order;
    }

    private function startRegister(string $id = 'KASSE-1'): CashRegister
    {
        $service = app(RksvService::class);
        $register = $service->create(null, $id, CashRegister::ENV_TEST, 'u123', 'geheim');
        $service->start($register);

        return $register->refresh();
    }

    private function verify(string $jws): bool
    {
        [$header, $payload, $signature] = explode('.', $jws);

        return openssl_verify(
            $header.'.'.$payload,
            Es256::rawToDer(Base64Url::decode($signature)),
            SimulatedSignatureDevice::publicKey(),
            OPENSSL_ALGO_SHA256
        ) === 1;
    }

    /**
     * @return array<int, string>
     */
    private function fields(RksvReceipt $receipt): array
    {
        return explode('_', $receipt->payloadText());
    }

    public function test_start_receipt_is_signed_and_starts_the_chain(): void
    {
        $register = $this->startRegister();

        $this->assertTrue($register->isActive());
        $this->assertNotEmpty($register->certificate_serial);

        $start = RksvReceipt::query()->sole();
        $fields = $this->fields($start);

        $this->assertSame(RksvReceipt::TYPE_START, $start->type);
        $this->assertSame(['', 'R1-AT1', 'KASSE-1', '1'], array_slice($fields, 0, 4));
        $this->assertSame(['0,00', '0,00', '0,00', '0,00', '0,00'], array_slice($fields, 5, 5));
        $this->assertSame(0, RksvService::decryptTurnover($fields[10], 'KASSE-1', '1', $register->aesKeyRaw()));
        $this->assertSame($register->certificate_serial, $fields[11]);
        $this->assertSame(base64_encode(substr(hash('sha256', 'KASSE-1', true), 0, 8)), $fields[12]);
        $this->assertTrue($this->verify($start->jws));
        $this->assertFalse($start->signature_failed);
    }

    public function test_payment_gets_signed_receipt_with_amounts_counter_and_qr(): void
    {
        $register = $this->startRegister();

        $payment = app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $receipt = RksvReceipt::query()->where('payment_id', $payment->id)->sole();
        $fields = $this->fields($receipt);

        $this->assertSame(2, $receipt->receipt_number);
        $this->assertSame(['10,00', '11,00', '0,00', '0,00', '0,00'], array_slice($fields, 5, 5));
        $this->assertSame(2100, RksvService::decryptTurnover($fields[10], 'KASSE-1', '2', $register->aesKeyRaw()));
        $start = RksvReceipt::query()->where('type', RksvReceipt::TYPE_START)->sole();
        $this->assertSame(base64_encode(substr(hash('sha256', $start->jws, true), 0, 8)), $fields[12]);
        $this->assertTrue($this->verify($receipt->jws));
        $this->assertSame(2100, $register->refresh()->turnover_cents);

        // Beleg: Kasse, Belegnummer und QR-Code
        $job = PrintJob::query()->where('payment_id', $payment->id)->sole();
        $this->assertSame($receipt->machineCode(), $job->payload['rksv']['qr']);

        $output = PrintOutput::create([
            'print_job_id' => $job->id,
            'printer_id' => Printer::create(['name' => 'Kassa', 'is_active' => true])->id,
            'quantity' => 1,
            'type' => PrintOutput::TYPE_RECEIPT,
            'status' => 'pending',
            'payload' => $job->payload,
        ]);

        $document = app(PrintOutputRenderer::class)->render($output);
        $lines = array_map('strval', $document->lines);
        $this->assertContains('Kasse: KASSE-1', $lines);
        $this->assertContains('Beleg-Nr.: 2', $lines);

        $qr = collect($document->lines)->first(fn ($line) => $line instanceof PrintLine && $line->qr !== null);
        $this->assertSame($receipt->machineCode(), $qr->qr);
        $this->assertStringStartsWith('_R1-AT1_KASSE-1_2_', $qr->qr);
    }

    public function test_club_without_register_and_vouchers_get_no_receipt(): void
    {
        app(PaymentService::class)->payRemaining($this->order(), 'cash');
        $this->assertSame(0, RksvReceipt::query()->count());

        $this->startRegister();
        $payment = app(PaymentService::class)->payRemaining($this->order(), Payment::VOUCHER);

        $this->assertNull(RksvReceipt::query()->where('payment_id', $payment->id)->first());
        $this->assertArrayNotHasKey('rksv', PrintJob::query()->where('payment_id', $payment->id)->sole()->payload);
    }

    public function test_failure_keeps_selling_and_collective_receipt_restores(): void
    {
        $register = $this->startRegister();
        SimulatedSignatureDevice::$failing = true;

        $payment = app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $receipt = RksvReceipt::query()->where('payment_id', $payment->id)->sole();
        $this->assertTrue($receipt->signature_failed);
        $this->assertSame(Base64Url::encode(RksvService::FAILED_SIGNATURE), explode('.', $receipt->jws)[2]);
        $this->assertNotNull($register->refresh()->failed_since);
        $this->assertTrue((bool) PrintJob::query()->where('payment_id', $payment->id)->sole()->payload['rksv']['failed']);

        // Ausfall bleibt bestehen, solange A-Trust nicht antwortet
        app(RksvService::class)->maintain();
        $this->assertNotNull($register->refresh()->failed_since);

        SimulatedSignatureDevice::$failing = false;

        // nächster Beleg ruft die Einheit nicht auf (kein Warten an der Kasse)
        $second = app(PaymentService::class)->payRemaining($this->order(), 'cash');
        $this->assertTrue(RksvReceipt::query()->where('payment_id', $second->id)->sole()->signature_failed);

        app(RksvService::class)->maintain();

        $this->assertNull($register->refresh()->failed_since);
        $collective = RksvReceipt::query()->where('type', RksvReceipt::TYPE_COLLECTIVE)->sole();
        $this->assertFalse($collective->signature_failed);
        $this->assertTrue($this->verify($collective->jws));
        $this->assertSame(4, $collective->receipt_number);
    }

    public function test_storno_of_paid_item_is_a_separate_signed_receipt(): void
    {
        $register = $this->startRegister();
        $printer = Printer::create(['name' => 'Kassa', 'is_active' => true]);
        Setting::putValue(Setting::RECEIPT_PRINTER_ID, $printer->id);

        $payment = app(PaymentService::class)->payRemaining($this->order(), 'cash');
        $original = RksvReceipt::query()->where('payment_id', $payment->id)->sole();
        $beer = OrderItem::query()->where('product_id', $this->beer->id)->where('payment_id', $payment->id)->first()
            ?? OrderItem::query()->where('product_id', $this->beer->id)->firstOrFail();

        app(OrderCancellationService::class)->cancel($beer, 1, 'Verschüttet');

        $storno = RksvReceipt::query()->where('type', RksvReceipt::TYPE_STORNO)->sole();
        $fields = $this->fields($storno);

        $this->assertSame($original->id, $storno->storno_of_id);
        $this->assertSame(['-5,00', '0,00', '0,00', '0,00', '0,00'], array_slice($fields, 5, 5));
        $this->assertSame('U1RP', $fields[10]);
        $this->assertSame(1600, $register->refresh()->turnover_cents);
        $this->assertTrue($this->verify($storno->jws));

        // Ursprünglicher Beleg bleibt wie signiert, mit Hinweis auf das Storno
        $payload = PrintJob::query()->where('payment_id', $payment->id)->sole()->payload;
        $this->assertEquals(21, $payload['amount']);
        $this->assertSame($storno->receipt_number, $payload['cancellations'][0]['rksv_receipt_number']);
        $this->assertEquals(16, (float) $payment->fresh()->amount);

        // Stornobeleg wird gedruckt
        $output = PrintOutput::query()->get()->first(fn (PrintOutput $o) => ! empty($o->payload['storno_of']));
        $this->assertNotNull($output);
        $lines = array_map('strval', app(PrintOutputRenderer::class)->render($output)->lines);
        $this->assertContains('Storno zu Beleg-Nr.: '.$original->receipt_number, $lines);
        $this->assertContains('GESAMT: -5,00 EUR', $lines);
    }

    public function test_monthly_and_annual_receipts_are_caught_up(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-15 10:00', 'Europe/Vienna'));
        $this->startRegister();

        Carbon::setTestNow(Carbon::parse('2027-01-03 10:00', 'Europe/Vienna'));
        $payment = app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $types = RksvReceipt::query()->orderBy('receipt_number')->pluck('type')->all();
        $this->assertSame([
            RksvReceipt::TYPE_START,
            RksvReceipt::TYPE_MONTHLY,
            RksvReceipt::TYPE_ANNUAL,
            RksvReceipt::TYPE_STANDARD,
        ], $types);
        $this->assertSame(4, RksvReceipt::query()->where('payment_id', $payment->id)->sole()->receipt_number);

        // Planer legt keinen weiteren an
        app(RksvService::class)->maintain();
        $this->assertSame(4, RksvReceipt::query()->count());

        Carbon::setTestNow();
    }

    public function test_receipts_cannot_be_changed_or_deleted_and_reset_is_blocked(): void
    {
        $this->startRegister();
        $receipt = RksvReceipt::query()->sole();

        try {
            $receipt->update(['amount_normal' => 5]);
            $this->fail('Änderung muss scheitern');
        } catch (LogicException) {
        }

        try {
            $receipt->delete();
            $this->fail('Löschen muss scheitern');
        } catch (LogicException) {
        }

        // nur der Prüfvermerk darf gesetzt werden
        $receipt->fresh()->update(['checked_at' => now()]);
        $this->assertNotNull($receipt->fresh()->checked_at);

        $this->expectException(RuntimeException::class);
        app(SystemResetService::class)->reset([SystemResetService::CATEGORY_SALES]);
    }

    public function test_dep_export_contains_all_receipts(): void
    {
        $register = $this->startRegister();
        app(PaymentService::class)->payRemaining($this->order(), 'cash');

        $dep = app(DepExporter::class)->export($register->refresh());

        $group = $dep['Belege-Gruppe'][0];
        $this->assertSame($register->certificate, $group['Signaturzertifikat']);
        $this->assertCount(2, $group['Belege-kompakt']);
        $this->assertSame(RksvReceipt::query()->orderBy('receipt_number')->pluck('jws')->all(), $group['Belege-kompakt']);
    }

    public function test_atrust_device_calls_sign_endpoint(): void
    {
        $payload = '_R1-AT1_K_1_2026-12-22T10:00:00_0,00_0,00_0,00_0,00_0,00_x_abc_y';
        $jws = Base64Url::encode('{"alg":"ES256"}').'.'.Base64Url::encode($payload).'.'.Base64Url::encode(str_repeat('s', 64));

        Http::fake([
            'https://rk.test/v2/u1/Sign/JWS' => Http::response(['result' => $jws]),
            'https://rk.test/v2/u1/Certificate' => Http::response([
                'Signaturzertifikat' => 'MIIB',
                'Zertifizierungsstellen' => ['MIIC'],
                'ZertifikatsseriennummerHex' => '0A1B',
            ]),
            'https://rk.test/v2/bad/*' => Http::response([], 401),
        ]);

        $device = new ATrustSignatureDevice('https://rk.test/v2', 'u1', 'pw');

        $this->assertSame($jws, $device->signJws($payload));
        $this->assertSame(['certificate' => 'MIIB', 'chain' => ['MIIC'], 'serial' => 'a1b'], $device->certificate());

        Http::assertSent(fn ($request) => $request->url() === 'https://rk.test/v2/u1/Sign/JWS'
            && $request['password'] === 'pw' && $request['jws_payload'] === $payload);

        $this->expectException(SignatureDeviceException::class);
        $this->expectExceptionMessage('Zugangsdaten abgelehnt');
        (new ATrustSignatureDevice('https://rk.test/v2', 'bad', 'pw'))->certificate();
    }

    public function test_admin_sets_up_and_starts_register(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        $club = Club::default();

        Livewire::test(RksvPage::class)
            ->call('openForm', $club->id)
            ->assertSet('registerId', 'MEIN-VEREIN-1')
            ->set('username', 'u123')
            ->set('password', 'geheim')
            ->call('save')
            ->assertHasNoErrors();

        $register = CashRegister::query()->sole();
        $this->assertSame(CashRegister::STATUS_SETUP, $register->status);
        $this->assertNotEmpty($register->certificate_serial);
        $this->assertSame('geheim', $register->atrust_password);

        Livewire::test(RksvPage::class)
            ->call('start', $register->id)
            ->assertSee('Daten für FinanzOnline')
            ->assertSee('Startbeleg Nr. 1 prüfen');

        $this->assertTrue($register->refresh()->isActive());

        Livewire::test(Dashboard::class)->assertSee('Startbeleg prüfen');

        $start = RksvReceipt::query()->sole();
        Livewire::test(RksvPage::class)->call('markChecked', $start->id);
        $this->assertNotNull($start->fresh()->checked_at);
        Livewire::test(Dashboard::class)->assertDontSee('Startbeleg prüfen');

        $this->get(route('admin.rksv.dep', $register))
            ->assertOk()
            ->assertHeader('Content-Disposition');

        $this->get(route('admin.rksv.receipt', $start))
            ->assertOk()
            ->assertSee('Startbeleg');
    }

    public function test_club_admin_cannot_open_other_clubs_register(): void
    {
        $register = $this->startRegister();
        $other = Club::create(['name' => 'Musikverein']);
        $clubAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $other->id]);

        $this->actingAs($clubAdmin)
            ->get(route('admin.rksv.dep', $register))
            ->assertForbidden();

        $this->actingAs($clubAdmin)
            ->get(route('admin.rksv'))
            ->assertOk()
            ->assertDontSee('KASSE-1');
    }
}
