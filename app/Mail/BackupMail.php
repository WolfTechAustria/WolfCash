<?php

namespace App\Mail;

use App\Support\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Datensicherung als Anhang (Admin → Datensicherung → "Per E-Mail senden").
 */
class BackupMail extends Mailable
{
    public function __construct(
        public string $filename,
        public string $path,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Datensicherung '.Branding::name().' – '.$this->filename);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.backup', with: [
            'businessName' => Branding::name(),
            'filename' => $this->filename,
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromPath($this->path)
                ->as($this->filename)
                ->withMime('application/octet-stream'),
        ];
    }
}
