<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\AdminOnly;
use App\Mail\TestMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\MailSettings;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

/**
 * Admin → Einstellungen → E-Mail: Mailserver (SMTP) für den Versand
 * des Tagesabschlusses, mit Test-Mail.
 */
class MailSettingsForm extends Component
{
    use AdminOnly;

    public string $host = '';

    public int $port = 587;

    public string $encryption = 'tls';

    public string $username = '';

    /** Leer lassen = gespeichertes Passwort behalten. */
    public string $password = '';

    public bool $removePassword = false;

    public bool $hasPassword = false;

    public string $fromAddress = '';

    public string $fromName = '';

    public string $recipients = '';

    public string $testRecipient = '';

    public function mount(MailSettings $mail): void
    {
        $this->host = $mail->host();
        $this->port = $mail->port();
        $this->encryption = $mail->encryption();
        $this->username = $mail->username();
        $this->hasPassword = $mail->hasPassword();
        $this->fromAddress = $mail->fromAddress();
        $this->fromName = (string) Setting::valueOf(MailSettings::FROM_NAME, '');
        $this->recipients = $mail->recipients();
        $this->testRecipient = MailSettings::parseAddresses($this->recipients)[0] ?? (string) auth()->user()?->email;
    }

    public function updatedEncryption(string $value): void
    {
        // Üblichen Port mitnehmen, solange noch der Standard der anderen Art eingestellt ist.
        if ($value === 'ssl' && $this->port === 587) {
            $this->port = 465;
        } elseif ($value === 'tls' && $this->port === 465) {
            $this->port = 587;
        }
    }

    public function save(MailSettings $mail): void
    {
        $this->validate([
            'host' => ['nullable', 'string', 'max:190'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'fromAddress' => [$this->host !== '' ? 'required' : 'nullable', 'email', 'max:190'],
            'fromName' => ['nullable', 'string', 'max:120'],
            'recipients' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                foreach (MailSettings::parseAddresses((string) $value) as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $fail("„{$address}“ ist keine gültige E-Mail-Adresse.");
                    }
                }
            }],
        ], [
            'fromAddress.required' => 'Ohne Absender-Adresse nehmen die meisten Mailserver keine E-Mail an.',
        ]);

        $mail->update([
            'host' => $this->host,
            'port' => $this->port,
            'encryption' => $this->encryption,
            'username' => $this->username,
            'from_address' => $this->fromAddress,
            'from_name' => $this->fromName,
            'recipients' => implode(', ', MailSettings::parseAddresses($this->recipients)),
        ], $this->removePassword ? '' : ($this->password !== '' ? $this->password : null));

        $this->recipients = $mail->recipients();
        $this->hasPassword = $mail->hasPassword();
        $this->password = '';
        $this->removePassword = false;

        app(ActivityLogger::class)->log(
            ActivityLog::SETTINGS_UPDATED,
            'E-Mail-Einstellungen gespeichert',
            // Nie das Passwort protokollieren.
            properties: [
                'mail_host' => $this->host,
                'mail_port' => $this->port,
                'mail_encryption' => $this->encryption,
                'mail_username' => $this->username,
                'mail_from_address' => $this->fromAddress,
                'mail_recipients' => $this->recipients,
            ],
        );

        session()->flash('mailSettingsSaved', 'E-Mail-Einstellungen gespeichert.');
    }

    public function sendTest(MailSettings $mail): void
    {
        $this->resetErrorBag('testRecipient');

        $this->validate(['testRecipient' => ['required', 'email']], [
            'testRecipient.required' => 'Bitte eine Adresse für die Test-Mail angeben.',
        ]);

        try {
            $mail->send([$this->testRecipient], new TestMail);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('testRecipient', 'Test-Mail fehlgeschlagen: '.$exception->getMessage());

            return;
        }

        session()->flash('mailTestSent', 'Test-Mail an '.$this->testRecipient.' gesendet.');
    }

    public function render(MailSettings $mail)
    {
        return view('livewire.admin.settings.mail-settings-form', [
            'configured' => $mail->isConfigured(),
            'encryptions' => MailSettings::ENCRYPTIONS,
        ]);
    }
}
