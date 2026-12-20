<?php

namespace App\Mail;

use App\Models\Club;
use App\Models\Event;
use App\Services\EventReport;
use App\Services\EventReportPdf;
use App\Support\Branding;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Gesamtauswertung einer Veranstaltung als PDF-Anhang.
 */
class EventReportMail extends Mailable
{
    public function __construct(public Event $event, public ?Club $club = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Veranstaltung „'.$this->event->name.'“ ('.$this->event->periodLabel().') – '
                .($this->club?->name ?? Branding::name()),
        );
    }

    public function content(): Content
    {
        $report = app(EventReport::class)->build($this->event, $this->club);

        return new Content(
            text: 'mail.event-report',
            with: [
                'event' => $this->event,
                'summary' => $report['summary'],
                'closedDays' => $report['closed_days'],
                'openDays' => $report['open_days'],
                'businessName' => $this->club?->name ?? Branding::name(),
                'clubMail' => $this->club !== null,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $pdf = app(EventReportPdf::class);

        return [
            Attachment::fromData(fn () => $pdf->render($this->event, $this->club), $pdf->filename($this->event, $this->club))
                ->withMime('application/pdf'),
        ];
    }
}
