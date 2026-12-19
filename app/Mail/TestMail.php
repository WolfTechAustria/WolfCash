<?php

namespace App\Mail;

use App\Support\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Test-Mail aus Admin → Einstellungen → E-Mail.
 */
class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Test-Mail von '.Branding::name());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.test', with: ['businessName' => Branding::name()]);
    }
}
