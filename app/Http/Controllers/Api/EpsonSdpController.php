<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Printer;
use App\Printing\EposPrintEncoder;
use App\Services\CloudPrintQueue;
use DOMDocument;
use DOMElement;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Epson Server Direct Print. Der Drucker schickt in einstellbarem Abstand
 * ein POST (Formulardaten) an die eingetragene Adresse:
 *
 *   ConnectionType=GetRequest   "Gibt es einen Bon?" – Antwort ist ein
 *                               PrintRequestInfo-XML mit ePOS-Print-Daten
 *                               oder leer
 *   ConnectionType=SetResponse  Druckergebnis in ResponseFile
 *                               (PrintResponseInfo-XML)
 *
 * Der Drucker wird über den geheimen Token in der Adresse erkannt, ID
 * (im Drucker eingestellt) wird nur zur Anzeige gespeichert.
 */
class EpsonSdpController extends Controller
{
    public const MEDIA_TYPE = 'application/vnd.epson.epos-print+xml';

    /*
     * Zeit in ms, die der Drucker für den Bon hat, bevor er einen Fehler
     * meldet.
     */
    private const PRINT_TIMEOUT_MS = 10000;

    public function __construct(
        private readonly CloudPrintQueue $queue,
    ) {
    }

    public function __invoke(Request $request, string $token): Response
    {
        $printer = $this->queue->printerForToken($token, Printer::CONNECTION_EPSON_SDP)
            ?? abort(404);

        $deviceId = $request->input('ID');
        $deviceId = is_string($deviceId) ? $deviceId : null;

        return match ($request->input('ConnectionType')) {
            'SetResponse' => $this->result($request, $printer, $deviceId),
            default => $this->request($printer, $deviceId),
        };
    }

    private function request(Printer $printer, ?string $deviceId): Response
    {
        $this->queue->recordContact($printer, deviceId: $deviceId);

        $document = $this->queue->next($printer);

        if (! $document) {
            return $this->xml('');
        }

        $body = '<?xml version="1.0" encoding="utf-8"?>'
            .'<PrintRequestInfo Version="2.00">'
            .'<ePOSPrint>'
            .'<Parameter>'
            .'<devid>local_printer</devid>'
            .'<timeout>'.self::PRINT_TIMEOUT_MS.'</timeout>'
            .'<printjobid>'.$document->job_token.'</printjobid>'
            .'</Parameter>'
            .'<PrintData>'
            .app(EposPrintEncoder::class)->encode($document->document())
            .'</PrintData>'
            .'</ePOSPrint>'
            .'</PrintRequestInfo>';

        $this->queue->markDelivered($document, self::MEDIA_TYPE);

        return $this->xml($body);
    }

    private function result(Request $request, Printer $printer, ?string $deviceId): Response
    {
        $results = $this->parseResults((string) $request->input('ResponseFile', ''));

        $last = end($results) ?: null;

        $this->queue->recordContact(
            $printer,
            $last === null ? null : ($last['success'] ? 'OK' : ($last['code'] ?: 'Fehler')),
            $deviceId,
        );

        foreach ($results as $result) {
            $document = $this->queue->findByToken($printer, $result['job_id'])
                ?? $this->queue->oldestDelivered($printer);

            if ($document) {
                $this->queue->markResult(
                    $document,
                    $result['success'],
                    'Drucker meldet: '.($result['code'] ?: 'Fehler'),
                );
            }
        }

        return $this->xml('');
    }

    /**
     * @return list<array{job_id: ?string, success: bool, code: string}>
     */
    private function parseResults(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $dom = new DOMDocument();

        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
            return [];
        }

        $results = [];

        foreach ($dom->getElementsByTagName('ePOSPrint') as $entry) {
            if (! $entry instanceof DOMElement) {
                continue;
            }

            $jobId = $entry->getElementsByTagName('printjobid')->item(0)?->textContent;
            $response = $entry->getElementsByTagName('response')->item(0);

            if (! $response instanceof DOMElement) {
                continue;
            }

            $results[] = [
                'job_id' => $jobId !== null ? trim($jobId) : null,
                'success' => strtolower($response->getAttribute('success')) === 'true',
                'code' => trim($response->getAttribute('code')),
            ];
        }

        return $results;
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/xml; charset=utf-8']);
    }
}
