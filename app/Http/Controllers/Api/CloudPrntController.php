<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Printer;
use App\Printing\PlainTextEncoder;
use App\Printing\StarPrntEncoder;
use App\Services\CloudPrintQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Star CloudPRNT. Der Drucker spricht immer dieselbe Adresse an:
 *
 *   POST    Abfrage: "Gibt es einen Bon?" (mit Druckerstatus)
 *   GET     Bon abholen (?type=<Medientyp>&token=<Job-Token>)
 *   DELETE  Druck bestätigen (?code=200%20OK&token=…), bei manchen
 *           Firmwares stattdessen GET mit ?delete
 *
 * Der Drucker wird über den geheimen Token in der Adresse erkannt.
 */
class CloudPrntController extends Controller
{
    /*
     * Bevorzugte Reihenfolge; der Drucker nimmt den ersten Typ, den er
     * kann. StarPRNT und Star Line Mode teilen die genutzten Befehle.
     */
    public const MEDIA_STARPRNT = 'application/vnd.star.starprnt';

    public const MEDIA_LINE = 'application/vnd.star.line';

    public const MEDIA_TEXT = 'text/plain';

    public const MEDIA_TYPES = [
        self::MEDIA_STARPRNT,
        self::MEDIA_LINE,
        self::MEDIA_TEXT,
    ];

    public function __construct(
        private readonly CloudPrintQueue $queue,
    ) {
    }

    public function __invoke(Request $request, string $token): Response|JsonResponse
    {
        $printer = $this->queue->printerForToken($token, Printer::CONNECTION_CLOUDPRNT)
            ?? abort(404);

        if ($request->isMethod('post')) {
            return $this->poll($request, $printer);
        }

        if ($request->isMethod('delete') || $request->query->has('delete')) {
            return $this->confirm($request, $printer);
        }

        return $this->fetch($request, $printer);
    }

    private function poll(Request $request, Printer $printer): JsonResponse
    {
        $mac = $request->input('printerMAC');

        $this->queue->recordContact(
            $printer,
            rawurldecode((string) $request->input('statusCode', '')),
            is_string($mac) ? $mac : null,
        );

        if ($request->boolean('printingInProgress')) {
            return response()->json(['jobReady' => false]);
        }

        $document = $this->queue->next($printer);

        if (! $document) {
            return response()->json(['jobReady' => false]);
        }

        return response()->json([
            'jobReady' => true,
            'mediaTypes' => self::MEDIA_TYPES,
            'jobToken' => $document->job_token,
            'deleteMethod' => 'DELETE',
        ]);
    }

    private function fetch(Request $request, Printer $printer): Response
    {
        if (! $printer->is_active) {
            abort(404);
        }

        $document = $this->queue->findByToken($printer, $request->query('token'))
            ?? $this->queue->next($printer);

        if (! $document || ! $document->isOpen()) {
            abort(404);
        }

        $type = (string) $request->query('type', self::MEDIA_STARPRNT);

        if (! in_array($type, self::MEDIA_TYPES, true)) {
            abort(415);
        }

        $rendered = $document->document();

        $body = $type === self::MEDIA_TEXT
            ? app(PlainTextEncoder::class)->encode($rendered)
            : app(StarPrntEncoder::class)->encode($rendered);

        $this->queue->markDelivered($document, $type);

        $headers = [
            'Content-Type' => $type === self::MEDIA_TEXT ? 'text/plain; charset=utf-8' : $type,
        ];

        if ($type === self::MEDIA_TEXT && $rendered->cutPaper) {
            $headers['X-Star-Cut'] = 'partial; feed=true';
        }

        return response($body, 200, $headers);
    }

    private function confirm(Request $request, Printer $printer): Response
    {
        $document = $this->queue->findByToken($printer, $request->query('token'))
            ?? $this->queue->oldestDelivered($printer);

        if ($document) {
            $code = rawurldecode((string) $request->query('code', '200 OK'));

            $this->queue->markResult(
                $document,
                str_starts_with($code, '2'),
                "Drucker meldet: {$code}",
            );
        }

        return response('', 200);
    }
}
