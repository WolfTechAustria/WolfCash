<?php

namespace App\Services;

use App\Mail\PasswordResetMail;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Passwort vergessen: Link per E-Mail über den Mailserver aus
 * Admin → Einstellungen → E-Mail (nicht über die .env-Mail).
 */
class PasswordResetService
{
    public function __construct(
        private MailSettings $mail,
        private ActivityLogger $logger,
    ) {}

    public function mailAvailable(): bool
    {
        return $this->mail->isConfigured();
    }

    /**
     * Sendet den Link, falls es das Konto gibt. Ob es das Konto gibt,
     * erfährt der Aufrufer bewusst nicht (keine Adressen erraten).
     *
     * @return bool false = Versand gescheitert (Mailserver)
     */
    public function sendLink(string $email, ?int $requestedBy = null): bool
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->first()
            ?? User::query()->where('email', trim($email))->first();

        if (! $user) {
            return true;
        }

        $token = Password::broker()->createToken($user);

        try {
            $this->mail->send([$user->email], new PasswordResetMail(
                $user,
                route('password.reset', ['token' => $token, 'email' => $user->email]),
                (int) config('auth.passwords.users.expire', 60),
            ));
        } catch (\Throwable $exception) {
            Log::warning('Passwort-Link nicht gesendet: '.$exception->getMessage());

            return false;
        }

        $this->logger->log(
            ActivityLog::PASSWORD_RESET_REQUESTED,
            'Link zum Zurücksetzen des Passworts gesendet an '.$user->name,
            $user,
            userId: $requestedBy,
        );

        return true;
    }

    /**
     * @return string Password::PASSWORD_RESET oder ein Fehlerstatus des Brokers
     */
    public function reset(string $email, string $token, string $password): string
    {
        $resetUser = null;

        $status = Password::broker()->reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $resetUser = $user;
            }
        );

        if ($resetUser) {
            $this->logger->log(
                ActivityLog::PASSWORD_RESET,
                'Passwort über E-Mail-Link zurückgesetzt: '.$resetUser->name,
                $resetUser,
                userId: $resetUser->id,
            );
        }

        return $status;
    }
}
