<?php

namespace Tests\Feature;

use App\Enums\PrintTextSize;
use App\Livewire\Admin\Printers\Index as PrintersIndex;
use App\Models\CloudPrintDocument;
use App\Models\Printer;
use App\Models\User;
use App\Printing\EposPrintEncoder;
use App\Printing\PrintLine;
use App\Printing\PrintTransport;
use App\Printing\RenderedPrint;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EpsonSdpTest extends TestCase
{
    use RefreshDatabase;

    private function epsonPrinter(array $attributes = []): Printer
    {
        return Printer::create([
            'name' => 'Theke',
            'connection_type' => Printer::CONNECTION_EPSON_SDP,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function url(Printer $printer): string
    {
        return '/api/epson-sdp/'.$printer->cloud_token;
    }

    private function getRequest(Printer $printer)
    {
        return $this->post($this->url($printer), [
            'ConnectionType' => 'GetRequest',
            'ID' => 'kassa-1',
            'Name' => 'TM-m30III',
        ]);
    }

    private function responseFile(string $jobId, bool $success, string $code = ''): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<PrintResponseInfo Version="2.00"><ePOSPrint>'
            .'<Parameter><devid>local_printer</devid><printjobid>'.$jobId.'</printjobid></Parameter>'
            .'<PrintResponse><response success="'.($success ? 'true' : 'false').'" code="'.$code.'" status="251658262" battery="0" '
            .'xmlns="http://www.epson-pos.com/schemas/2011/03/epos-print"/></PrintResponse>'
            .'</ePOSPrint></PrintResponseInfo>';
    }

    public function test_epson_printer_gets_own_url(): void
    {
        $printer = $this->epsonPrinter();

        $this->assertNotEmpty($printer->cloud_token);
        $this->assertStringEndsWith('/api/epson-sdp/'.$printer->cloud_token, $printer->cloudUrl());
        $this->assertSame('Epson Server Direct Print', $printer->connectionLabel());
    }

    public function test_full_server_direct_print_cycle(): void
    {
        $printer = $this->epsonPrinter();

        $this->getRequest($printer)->assertOk()->assertContent('');

        $printer->refresh();
        $this->assertTrue($printer->isCloudOnline());
        $this->assertSame('kassa-1', $printer->cloud_device_id);

        app(PrintTransport::class)->print($printer, new RenderedPrint(
            title: 'Tisch 4',
            lines: ['1x Käsespätzle & Salat', new PrintLine('2x Bier', bold: true, size: PrintTextSize::Double)],
            openDrawer: true,
        ));

        $xml = $this->getRequest($printer)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/xml; charset=utf-8')
            ->getContent();

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'gültiges XML');

        $jobId = $dom->getElementsByTagName('printjobid')->item(0)->textContent;
        $this->assertSame(CloudPrintDocument::sole()->job_token, $jobId);
        $this->assertSame('local_printer', $dom->getElementsByTagName('devid')->item(0)->textContent);

        $this->assertStringContainsString('Käsespätzle &amp; Salat', $xml);
        $this->assertStringContainsString('<text em="true" width="2" height="2"/>', $xml);
        $this->assertStringContainsString('<pulse drawer="drawer_1" time="pulse_100"/>', $xml);
        $this->assertStringContainsString('<cut type="feed"/>', $xml);

        $this->assertSame(CloudPrintDocument::STATUS_DELIVERED, CloudPrintDocument::sole()->status);

        // Abgeholter Bon wird nicht noch einmal angeboten.
        $this->getRequest($printer)->assertContent('');

        $this->post($this->url($printer), [
            'ConnectionType' => 'SetResponse',
            'ID' => 'kassa-1',
            'ResponseFile' => $this->responseFile($jobId, true),
        ])->assertOk();

        $this->assertSame(CloudPrintDocument::STATUS_PRINTED, CloudPrintDocument::sole()->status);
        $this->assertSame('OK', $printer->fresh()->last_status);
    }

    public function test_printer_error_marks_document_failed(): void
    {
        $printer = $this->epsonPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', ['x']));

        $this->getRequest($printer);
        $jobId = CloudPrintDocument::sole()->job_token;

        $this->post($this->url($printer), [
            'ConnectionType' => 'SetResponse',
            'ResponseFile' => $this->responseFile($jobId, false, 'EPTR_REC_EMPTY'),
        ])->assertOk();

        $document = CloudPrintDocument::sole();
        $this->assertSame(CloudPrintDocument::STATUS_FAILED, $document->status);
        $this->assertSame('Drucker meldet: EPTR_REC_EMPTY', $document->error_message);
        $this->assertSame('EPTR_REC_EMPTY', $printer->fresh()->last_status);
    }

    public function test_broken_response_file_changes_nothing(): void
    {
        $printer = $this->epsonPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', ['x']));
        $this->getRequest($printer);

        $this->post($this->url($printer), [
            'ConnectionType' => 'SetResponse',
            'ResponseFile' => '<kaputt',
        ])->assertOk();

        $this->assertSame(CloudPrintDocument::STATUS_DELIVERED, CloudPrintDocument::sole()->status);
    }

    public function test_token_of_other_connection_type_is_rejected(): void
    {
        $star = Printer::create(['name' => 'Star', 'connection_type' => Printer::CONNECTION_CLOUDPRNT]);
        $epson = $this->epsonPrinter();

        $this->post('/api/epson-sdp/'.$star->cloud_token, ['ConnectionType' => 'GetRequest'])->assertNotFound();
        $this->postJson('/api/cloudprnt/'.$epson->cloud_token, [])->assertNotFound();
        $this->post('/api/epson-sdp/falsch', ['ConnectionType' => 'GetRequest'])->assertNotFound();
    }

    public function test_inactive_printer_gets_nothing(): void
    {
        $printer = $this->epsonPrinter();
        app(PrintTransport::class)->print($printer, new RenderedPrint('Bon', []));
        $printer->update(['is_active' => false]);

        $this->getRequest($printer)->assertContent('');
    }

    public function test_encoder_strips_control_characters(): void
    {
        $xml = app(EposPrintEncoder::class)->encode(new RenderedPrint('Bon', ["A\x1B<b>"]));

        $this->assertStringContainsString('<text>A&lt;b&gt;&#10;</text>', $xml);
        $this->assertTrue((new DOMDocument())->loadXML($xml));
    }

    public function test_admin_can_create_epson_printer(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(PrintersIndex::class)
            ->set('name', 'Theke')
            ->set('connection_type', Printer::CONNECTION_EPSON_SDP)
            ->set('ip_address', '192.168.1.50')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('/api/epson-sdp/')
            ->assertSee('Epson Server Direct Print');

        $printer = Printer::sole();
        $this->assertTrue($printer->isEpsonSdp());
        $this->assertNull($printer->ip_address);
    }
}
