<?php

namespace App\Services;

use App\Mail\PasswordResetMail;
use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Passwort vergessen und Einladung neuer Benutzer: Link per E-Mail über
 * den Mailserver aus
 * Admin → Einstellungen → E-Mail (nicht über die .env-Mail).
 */
class PasswordResetService
{
    /** Broker für Einladungen, siehe config/auth.php */
    private const INVITATIONS = 'invitations';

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
                $this->publicUrl('password.reset', $token, $user),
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
     * Einladung an einen Benutzer, der sein Passwort selbst vergibt.
     *
     * @return bool false = Versand gescheitert (Mailserver)
     */
    public function sendInvitation(User $user, ?int $requestedBy = null): bool
    {
        $token = Password::broker(self::INVITATIONS)->createToken($user);

        try {
            $this->mail->send([$user->email], new UserInvitationMail(
                $user,
                $this->publicUrl('password.invitation', $token, $user),
                intdiv((int) config('auth.passwords.invitations.expire'), 24 * 60),
            ));
        } catch (\Throwable $exception) {
            Log::warning('Einladung nicht gesendet: '.$exception->getMessage());

            return false;
        }

        $this->logger->log(
            ActivityLog::PASSWORD_RESET_REQUESTED,
            'Einladung gesendet an '.$user->name,
            $user,
            userId: $requestedBy,
        );

        return true;
    }

    /**
     * Immer die öffentliche Adresse (APP_URL), nicht die des Aufrufs: Der
     * Link soll auch funktionieren, wenn der Admin im lokalen Netz über die
     * IP arbeitet, und ein gefälschter Host-Header darf ihn nicht umlenken.
     */
    private function publicUrl(string $route, string $token, User $user): string
    {
        return rtrim((string) config('app.url'), '/')
            .route($route, ['token' => $token, 'email' => $user->email], false);
    }

    /**
     * @return string Password::PASSWORD_RESET oder ein Fehlerstatus des Brokers
     */
    public function reset(string $email, string $token, string $password, bool $invitation = false): string
    {
        // Eine Einladung gilt nur, solange noch kein Passwort vergeben wurde.
        if ($invitation && ! User::query()->where('email', $email)->whereNotNull('invited_at')->exists()) {
            return Password::INVALID_TOKEN;
        }

        $resetUser = null;

        $status = Password::broker($invitation ? self::INVITATIONS : null)->reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'invited_at' => null,
                ])->save();

                $resetUser = $user;
            }
        );

        if ($resetUser) {
            $this->logger->log(
                ActivityLog::PASSWORD_RESET,
                ($invitation ? 'Passwort über Einladung festgelegt: ' : 'Passwort über E-Mail-Link zurückgesetzt: ').$resetUser->name,
                $resetUser,
                userId: $resetUser->id,
            );
        }

        return $status;
    }
}
