<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Event;
use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/**
 * Gesamtauswertung einer Veranstaltung als PDF (aus den Tagesabschlüssen).
 */
class EventReportPdf
{
    public function __construct(private readonly EventReport $report) {}

    public function filename(Event $event, ?Club $club = null): string
    {
        return 'veranstaltung-'.Str::slug($event->name ?: 'bericht')
            .'-'.$event->starts_on->format('Y-m-d')
            .($club ? '-'.Str::slug($club->short_name ?: $club->name) : '')
            .'.pdf';
    }

    public function render(Event $event, ?Club $club = null): string
    {
        $report = $this->report->build($event, $club);

        return Pdf::loadView('admin.events.pdf', [
            ...$report,
            'event' => $event,
            'businessName' => Branding::name(),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->output();
    }
}
