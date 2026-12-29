<?php

namespace App\Livewire\Auth;

use App\Services\PasswordResetService;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Neues Passwort über den Link aus der E-Mail festlegen (Passwort
 * vergessen oder Einladung).
 */
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public bool $invitation = false;

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token, bool $invitation = false): void
    {
        $this->token = $token;
        $this->invitation = $invitation;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(PasswordResetService $reset)
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'password.required' => 'Bitte ein neues Passwort angeben.',
            'password.confirmed' => 'Die Passwörter stimmen nicht überein.',
            'password.min' => 'Das Passwort muss mindestens 8 Zeichen haben.',
        ]);

        $status = $reset->reset($this->email, $this->token, $this->password, $this->invitation);

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', match ($status) {
                Password::RESET_THROTTLED => 'Bitte kurz warten und erneut versuchen.',
                default => $this->invitation
                    ? 'Die Einladung ist ungültig, abgelaufen oder wurde schon verwendet. Bitte einen Administrator um eine neue.'
                    : 'Der Link ist ungültig oder abgelaufen. Bitte einen neuen Link anfordern.',
            });

            return null;
        }

        session()->flash('status', 'Dein Passwort wurde '.($this->invitation ? 'gespeichert' : 'geändert').'. Du kannst dich jetzt anmelden.');

        return redirect()->route('login');
    }

    public function render()
    {
        return view('livewire.auth.reset-password');
    }
}
