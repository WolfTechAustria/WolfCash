<?php

namespace App\Livewire\Auth;

use App\Services\PasswordResetService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Passwort vergessen: Link per E-Mail anfordern.
 */
class ForgotPassword extends Component
{
    public string $email = '';

    public ?string $status = null;

    public function sendLink(PasswordResetService $reset): void
    {
        $this->validate(['email' => ['required', 'email']], [
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
        ]);

        if (! $reset->mailAvailable()) {
            $this->addError('email', 'Der E-Mail-Versand ist nicht eingerichtet. Bitte einen Administrator, dein Passwort unter Benutzer neu zu setzen.');

            return;
        }

        // Höchstens 3 Anfragen je Adresse und Gerät in 10 Minuten
        $key = 'password-reset:'.Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('email', 'Zu viele Anfragen. Bitte in '.ceil(RateLimiter::availableIn($key) / 60).' Minuten erneut versuchen.');

            return;
        }

        RateLimiter::hit($key, 600);

        if (! $reset->sendLink($this->email)) {
            $this->addError('email', 'Die E-Mail konnte nicht gesendet werden. Bitte später erneut versuchen oder einen Administrator fragen.');

            return;
        }

        $this->status = 'Falls es ein Konto mit dieser Adresse gibt, ist jetzt eine E-Mail mit einem Link unterwegs. Bitte auch im Spam-Ordner nachsehen.';
        $this->reset('email');
    }

    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}
