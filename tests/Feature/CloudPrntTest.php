<?php

namespace Tests\Feature;

use App\Enums\PrintTextSize;
use App\Livewire\Admin\Printers\Index as PrintersIndex;
use App\Models\CloudPrintDocument;
use App\Models\Printer;
use App\Models\User;
use App\Printing\PrintLine;
use App\Printing\PrintTransport;
use App\Printing\RenderedPrint;
use App\Printing\StarPrntEncoder;
use App\Services\PrinterTestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CloudPrntTest extends TestCase
{
    use RefreshDatabase;

    private function cloudPrinter(array $attributes = []): Printer
    {
        return Printer::create([
            'name' => 'Küche',
            'connection_type' => Printer::CONNECTION_CLOUDPRNT,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function url(Printer $printer, string $query = ''): string
    {
        return '/api/cloudprnt/'.$printer->cloud_token.$query;
    }

    public function test_cloud_printer_gets_secret_url(): void
    {
        $printer = $this->cloudPrinter();

        $this->assertNotEmpty($printer->cloud_token);
        $this->assertStringEndsWith('/api/cloudprnt/'.$printer->cloud_token, $printer->cloudUrl());

        $network = Printer::create(['name' => 'Bar', 'connection_type' => Printer::CONNECTION_NETWORK]);
        $this->assertNull($network->cloud_token);
    }

    public function test_print_for_cloud_printer_is_queued_instead_of_sent(): void
    {
        config(['printing.driver' => 'escpos_network']);

        $printer = $this->cloudPrinter();

        // Würde der Netzwerktreiber benutzt, schlüge der Druck ohne IP fehl.
        app(PrinterTestService::class)->printTest($printer);

        $document = CloudPrintDocument::sole();
        $this->assertSame(CloudPrintDocument::STATUS_QUEUED, $document->status);
        $this->assertSame('TESTDRUCK', $document->document()->title);
    }

    public function test_network_printer_still_uses_configured_driver(): void
    {
        $printer = Printer::create(['name' => 'Bar', 'is_active' => true]);

        app(PrintTransport::class)->print($printer, new RenderedPrint('X', ['a']));

        $this->assertSame(0, CloudPrintDocument::count());
    }

    public function test_full_cloudprnt_cycle(): void
    {
        $printer = $this->cloudPrinter();

        $this->postJson($this->url($printer), [
            'status' => '23 6 0 0 0 0 0 0 0 ',
            'printerMAC' => '00:11:62:aa:bb:cc',
            'statusCode' => '200%20OK',
            'printingInProgress' => false,
        ])->assertOk()->assertExactJson(['jobReady' => false]);

        $printer->refresh();
        $this->assertTrue($printer->isCloudOnline());
        $this->assertSame('200 OK', $printer->last_status);
        $this->assertSame('00:11:62:aa:bb:cc', $printer->cloud_device_id);

        app(PrintTransport::class)->print($printer, new RenderedPrint(
            title: 'Tisch 4',
            lines: ['1x Schnitzel', new PrintLine('2x Bier', bold: true, size: PrintTextSize::Double)],
            openDrawer: true,
        ));

        $poll = $this->postJson($this->url($printer), ['statusCode' => '200%20OK'])
            ->assertOk()
            ->assertJsonPath('jobReady', true)
            ->assertJsonPath('mediaTypes.0', 'application/vnd.star.starprnt');

        $jobToken = $poll->json('jobToken');
        $this->assertNotEmpty($jobToken);

        $response = $this->get($this->url($printer, '?mac=00:11:62:aa:bb:cc&type=application/vnd.star.starprnt&token='.$jobToken))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.star.starprnt');

        $body = $response->getContent();
        $this->assertStringContainsString('Tisch 4', $body);
        $this->assertStringContainsString("\x1Bi\x01\x01", $body, 'doppelt groß');
        $this->assertStringContainsString("\x07", $body, 'Kassenlade');
        $this->assertStringEndsWith("\x1Bd\x03", $body, 'Schnitt');

        $this->assertSame(CloudPrintDocument::STATUS_DELIVERED, CloudPrintDocument::sole()->status);

        // Abgeholter Bon wird nicht noch einmal angeboten.
        $this->postJson($this->url($printer), [])->assertJsonPath('jobReady', false);

        $this->delete($this->url($printer, '?mac=x&code=200%20OK&token='.$jobToken))->assertOk();

        $document = CloudPrintDocument::sole();
        $this->assertSame(CloudPrintDocument::STATUS_PRINTED, $document->status);
        $this->assertNotNull($document->printed_at);
    }

    public function test_printer_error_on_confirm_marks_document_failed(): void
    {
        $printer = $this->cloudPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', ['x']));

        $token = $this->postJson($this->url($printer), [])->json('jobToken');
        $this->get($this->url($printer, '?type=text/plain&token='.$token))
            ->assertOk()
            ->assertHeader('X-Star-Cut', 'partial; feed=true');

        // Manche Firmwares bestätigen per GET statt DELETE.
        $this->get($this->url($printer, '?delete&code=410%20Paper%20Out&token='.$token))->assertOk();

        $document = CloudPrintDocument::sole();
        $this->assertSame(CloudPrintDocument::STATUS_FAILED, $document->status);
        $this->assertSame('Drucker meldet: 410 Paper Out', $document->error_message);
    }

    public function test_unconfirmed_document_is_failed_not_reprinted(): void
    {
        $printer = $this->cloudPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', ['x']));

        $token = $this->postJson($this->url($printer), [])->json('jobToken');
        $this->get($this->url($printer, '?type=application/vnd.star.starprnt&token='.$token))->assertOk();

        $this->travel(5)->minutes();

        $this->postJson($this->url($printer), [])->assertJsonPath('jobReady', false);
        $this->assertSame(CloudPrintDocument::STATUS_FAILED, CloudPrintDocument::sole()->status);
    }

    public function test_documents_are_printed_in_order(): void
    {
        $printer = $this->cloudPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Erster', []));
        app(PrintTransport::class)->print($printer, new RenderedPrint('Zweiter', []));

        $token = $this->postJson($this->url($printer), [])->json('jobToken');
        $body = $this->get($this->url($printer, '?type=text/plain&token='.$token))->getContent();

        $this->assertStringStartsWith('Erster', $body);
    }

    public function test_inactive_printer_gets_nothing_and_unknown_token_is_404(): void
    {
        $printer = $this->cloudPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', []));
        $printer->update(['is_active' => false]);

        $this->postJson($this->url($printer), [])->assertJsonPath('jobReady', false);
        $this->postJson('/api/cloudprnt/falsch', [])->assertNotFound();

        $network = Printer::create(['name' => 'Bar']);
        $network->forceFill(['cloud_token' => 'netz'])->save();
        $this->postJson('/api/cloudprnt/netz', [])->assertNotFound();
    }

    public function test_encoder_strips_control_characters_and_converts_umlauts(): void
    {
        $bytes = app(StarPrntEncoder::class)->encode(new RenderedPrint('Bon', ["Käse\x1B@€"]));

        $this->assertStringContainsString("K\xE4se@\x80", $bytes);
        $this->assertStringNotContainsString("\x1B@\x80", $bytes);
    }

    public function test_admin_can_create_cloud_printer_without_ip(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(PrintersIndex::class)
            ->set('name', 'Theke')
            ->set('connection_type', Printer::CONNECTION_CLOUDPRNT)
            ->set('ip_address', '192.168.1.50')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('/api/cloudprnt/');

        $printer = Printer::sole();
        $this->assertTrue($printer->isCloudPrnt());
        $this->assertNull($printer->ip_address);
        $this->assertNotNull($printer->cloud_token);

        Livewire::test(PrintersIndex::class)
            ->call('edit', $printer->id)
            ->assertSet('connection_type', Printer::CONNECTION_CLOUDPRNT);
    }

    public function test_admin_rejects_unknown_connection_type(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(PrintersIndex::class)
            ->set('name', 'Theke')
            ->set('connection_type', 'usb')
            ->call('save')
            ->assertHasErrors('connection_type');
    }

    public function test_printer_without_categories_can_be_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $printer = $this->cloudPrinter();

        Livewire::test(PrintersIndex::class)->call('delete', $printer->id)->assertHasNoErrors();

        $this->assertSame(0, Printer::count());
    }
}
