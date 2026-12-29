<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Einladung an einen neu angelegten Benutzer: Passwort selbst festlegen.
 */
class UserInvitationMail extends Mailable
{
    public function __construct(public User $user, public string $url, public int $days) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dein Zugang – '.Branding::name());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.user-invitation');
    }
}
