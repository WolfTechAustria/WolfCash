<?php

namespace App\Mail;

use App\Models\Club;
use App\Models\DailyClosing;
use App\Support\ClosingSnapshot;
use App\Services\DailyClosingPdf;
use App\Support\Branding;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tagesabschluss als PDF-Anhang (Admin → Tagesabschlüsse bzw.
 * Tagesübersicht → „Per E-Mail senden“).
 */
class DailyClosingMail extends Mailable
{
    /**
     * @param  Club|null  $club  nur dieser Verein
     */
    public function __construct(public DailyClosing $closing, public ?Club $club = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tagesabschluss '.$this->closing->business_date->format('d.m.Y')
                .' – '.($this->club?->name ?? Branding::name()),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.daily-closing',
            with: [
                'closing' => $this->closing,
                'summary' => ($this->club
                    ? ClosingSnapshot::forClub($this->closing->snapshot ?? [], $this->club)
                    : ($this->closing->snapshot ?? []))['summary'] ?? [],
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
        $pdf = app(DailyClosingPdf::class);

        return [
            Attachment::fromData(fn () => $pdf->render($this->closing, $this->club), $pdf->filename($this->closing, $this->club))
                ->withMime('application/pdf'),
        ];
    }
}
