<?php

namespace App\Services;

use Throwable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use App\Models\Setting;
use App\Support\Branding;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Mailserver (SMTP) aus Admin → Einstellungen → E-Mail.
 *
 * Bewusst nicht in Setting::keys(): Ein System-Reset vor einer neuen
 * Veranstaltung soll den Mailserver behalten. Das Passwort wird
 * verschlüsselt gespeichert und nie wieder angezeigt.
 */
class MailSettings
{
    /** Ergebnis des letzten Versands. */
    public const STATUS_CACHE = 'mail:status';

    public const HOST = 'mail_host';

    public const PORT = 'mail_port';

    /** 'tls' = STARTTLS bzw. automatisch, 'ssl' = SSL/TLS (meist Port 465) */
    public const ENCRYPTION = 'mail_encryption';

    public const USERNAME = 'mail_username';

    public const PASSWORD = 'mail_password';

    public const FROM_ADDRESS = 'mail_from_address';

    public const FROM_NAME = 'mail_from_name';

    /** Vorbelegte Empfänger für den Versand (durch Komma getrennt). */
    public const RECIPIENTS = 'mail_recipients';

    /** Name des zur Laufzeit konfigurierten Mailers. */
    public const MAILER = 'wolfcash_smtp';

    public const ENCRYPTIONS = [
        'tls' => 'STARTTLS (Port 587)',
        'ssl' => 'SSL/TLS (Port 465)',
    ];

    public function host(): string
    {
        return trim((string) Setting::valueOf(self::HOST, ''));
    }

    public function port(): int
    {
        return (int) Setting::valueOf(self::PORT, 587) ?: 587;
    }

    public function encryption(): string
    {
        $value = (string) Setting::valueOf(self::ENCRYPTION, 'tls');

        return array_key_exists($value, self::ENCRYPTIONS) ? $value : 'tls';
    }

    public function username(): string
    {
        return trim((string) Setting::valueOf(self::USERNAME, ''));
    }

    public function hasPassword(): bool
    {
        return $this->password() !== '';
    }

    public function fromAddress(): string
    {
        return trim((string) Setting::valueOf(self::FROM_ADDRESS, ''));
    }

    public function fromName(): string
    {
        $name = trim((string) Setting::valueOf(self::FROM_NAME, ''));

        return $name !== '' ? $name : Branding::name();
    }

    public function recipients(): string
    {
        return trim((string) Setting::valueOf(self::RECIPIENTS, ''));
    }

    /**
     * Mindestens Server und Absender – ohne Absender lehnen fast alle
     * Mailserver ab.
     */
    public function isConfigured(): bool
    {
        return $this->host() !== '' && $this->fromAddress() !== '';
    }

    /**
     * @param  array{host: string, port: int, encryption: string, username: string, from_address: string, from_name: string, recipients: string}  $values
     * @param  ?string  $password  null = unverändert, '' = entfernen
     */
    public function update(array $values, ?string $password = null): void
    {
        Setting::putValue(self::HOST, trim($values['host']));
        Setting::putValue(self::PORT, (int) $values['port']);
        Setting::putValue(self::ENCRYPTION, $values['encryption']);
        Setting::putValue(self::USERNAME, trim($values['username']));
        Setting::putValue(self::FROM_ADDRESS, trim($values['from_address']));
        Setting::putValue(self::FROM_NAME, trim($values['from_name']));
        Setting::putValue(self::RECIPIENTS, trim($values['recipients']));

        if ($password !== null) {
            Setting::putValue(self::PASSWORD, $password === '' ? null : Crypt::encryptString($password));
        }
    }

    /**
     * Adressliste aus "a@x.at, b@y.at; c@z.at".
     *
     * @return list<string>
     */
    public static function parseAddresses(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            'trim',
            preg_split('/[,;\s]+/', $value) ?: []
        ))));
    }

    /**
     * Synchron senden: Fehler (Server nicht erreichbar, Anmeldung
     * abgelehnt …) sollen sofort in der Oberfläche erscheinen.
     *
     * @param  list<string>  $to
     */
    public function send(array $to, Mailable $mailable): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('E-Mail ist nicht eingerichtet (Admin → Einstellungen → E-Mail).');
        }

        if ($to === []) {
            throw new RuntimeException('Bitte mindestens eine Empfänger-Adresse angeben.');
        }

        $mailable->from($this->fromAddress(), $this->fromName());

        /*
         * Eigener, benannter Mailer mit den Werten aus dem Admin. Vorher
         * verwerfen, damit geänderte Einstellungen sofort gelten.
         */
        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'scheme' => $this->encryption() === 'ssl' ? 'smtps' : 'smtp',
            'host' => $this->host(),
            'port' => $this->port(),
            'username' => $this->username() !== '' ? $this->username() : null,
            'password' => $this->hasPassword() ? $this->password() : null,
            'timeout' => 20,
        ]]);

        Mail::purge(self::MAILER);

        try {
            Mail::mailer(self::MAILER)->to($to)->send($mailable);
        } catch (Throwable $exception) {
            Cache::forever(self::STATUS_CACHE, [
                ...(Cache::get(self::STATUS_CACHE) ?? []),
                'last_error' => mb_substr($exception->getMessage(), 0, 300),
                'last_error_at' => now()->toIso8601String(),
            ]);

            throw $exception;
        }

        Cache::forever(self::STATUS_CACHE, [
            ...(Cache::get(self::STATUS_CACHE) ?? []),
            'last_success_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Letzter Versand (Badge „E-Mail“ auf der Übersicht).
     *
     * @return array{last_success_at: ?\Illuminate\Support\Carbon, last_error: ?string, last_error_at: ?\Illuminate\Support\Carbon}
     */
    public function status(): array
    {
        $status = Cache::get(self::STATUS_CACHE) ?? [];

        return [
            'last_success_at' => isset($status['last_success_at']) ? Carbon::parse($status['last_success_at']) : null,
            'last_error' => $status['last_error'] ?? null,
            'last_error_at' => isset($status['last_error_at']) ? Carbon::parse($status['last_error_at']) : null,
        ];
    }

    private function password(): string
    {
        $stored = (string) Setting::valueOf(self::PASSWORD, '');

        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            // APP_KEY gewechselt: Passwort muss neu eingegeben werden.
            return '';
        }
    }
}
