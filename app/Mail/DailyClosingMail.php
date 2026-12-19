<?php

namespace App\Mail;

use App\Models\DailyClosing;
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
    public function __construct(public DailyClosing $closing) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tagesabschluss '.$this->closing->business_date->format('d.m.Y').' – '.Branding::name(),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.daily-closing',
            with: [
                'closing' => $this->closing,
                'summary' => $this->closing->snapshot['summary'] ?? [],
                'businessName' => Branding::name(),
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
            Attachment::fromData(fn () => $pdf->render($this->closing), $pdf->filename($this->closing))
                ->withMime('application/pdf'),
        ];
    }
}
