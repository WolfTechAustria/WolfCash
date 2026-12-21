<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(public User $user, public string $url, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Passwort zurücksetzen – '.Branding::name());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.password-reset');
    }
}
