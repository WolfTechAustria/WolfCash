<?php

namespace App\Livewire\Admin\Backups;

use App\Livewire\Concerns\AdminOnly;
use App\Mail\BackupMail;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use App\Services\MailSettings;
use InvalidArgumentException;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Datensicherungen ansehen, anlegen, herunterladen, per E-Mail senden
 * und löschen. Wiederherstellen bewusst nur per Konsole (Anleitung).
 */
class Index extends Component
{
    use AdminOnly;

    /** Größere Sicherungen werden nicht per E-Mail verschickt. */
    public const MAIL_MAX_BYTES = 10 * 1024 * 1024;

    public string $recipients = '';

    /** Sicherung, für die das E-Mail-Formular offen ist. */
    public ?string $mailFor = null;

    public function mount(MailSettings $mail): void
    {
        $this->recipients = $mail->recipients();
    }

    public function create(BackupService $backups, ActivityLogger $logger): void
    {
        try {
            $name = $backups->create();
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('backups', 'Datensicherung fehlgeschlagen: '.$exception->getMessage());

            return;
        }

        $logger->log(ActivityLog::BACKUP_CREATED, 'Datensicherung erstellt: '.$name, properties: ['name' => $name, 'trigger' => 'manual']);
        session()->flash('success', 'Datensicherung '.$name.' wurde erstellt.');
    }

    public function download(string $name, BackupService $backups): ?BinaryFileResponse
    {
        try {
            $path = $backups->path($name);
        } catch (InvalidArgumentException $exception) {
            $this->addError('backups', $exception->getMessage());

            return null;
        }

        app(ActivityLogger::class)->log(ActivityLog::BACKUP_CREATED, 'Datensicherung heruntergeladen: '.$name, properties: ['name' => $name, 'action' => 'download']);

        return response()->download($path, $name);
    }

    public function delete(string $name, BackupService $backups, ActivityLogger $logger): void
    {
        try {
            $backups->delete($name);
        } catch (InvalidArgumentException $exception) {
            $this->addError('backups', $exception->getMessage());

            return;
        }

        $logger->log(ActivityLog::BACKUP_CREATED, 'Datensicherung gelöscht: '.$name, properties: ['name' => $name, 'action' => 'delete']);
    }

    public function toggleMail(string $name): void
    {
        $this->mailFor = $this->mailFor === $name ? null : $name;
        $this->resetErrorBag('recipients');
    }

    public function send(BackupService $backups, MailSettings $mail, ActivityLogger $logger): void
    {
        if ($this->mailFor === null) {
            return;
        }

        $addresses = MailSettings::parseAddresses($this->recipients);

        if ($addresses === []) {
            $this->addError('recipients', 'Bitte mindestens eine E-Mail-Adresse angeben.');

            return;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $this->addError('recipients', "„{$address}“ ist keine gültige E-Mail-Adresse.");

                return;
            }
        }

        try {
            $path = $backups->path($this->mailFor);
        } catch (InvalidArgumentException $exception) {
            $this->addError('recipients', $exception->getMessage());

            return;
        }

        if (filesize($path) > self::MAIL_MAX_BYTES) {
            $this->addError('recipients', 'Die Sicherung ist größer als 10 MB und kann nicht per E-Mail verschickt werden. Bitte herunterladen.');

            return;
        }

        try {
            $mail->send($addresses, new BackupMail($this->mailFor, $path));
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('recipients', 'Versand fehlgeschlagen: '.$exception->getMessage());

            return;
        }

        $logger->log(ActivityLog::BACKUP_CREATED, 'Datensicherung per E-Mail gesendet: '.$this->mailFor, properties: [
            'name' => $this->mailFor,
            'action' => 'mail',
            'recipients' => $addresses,
        ]);

        session()->flash('success', 'Datensicherung '.$this->mailFor.' an '.implode(', ', $addresses).' gesendet.');
        $this->mailFor = null;
    }

    public function render(BackupService $backups, MailSettings $mail)
    {
        return view('livewire.admin.backups.index', [
            'backups' => $backups->all(),
            'status' => $backups->status(),
            'mailConfigured' => $mail->isConfigured(),
            'keep' => BackupService::KEEP,
            'mailMaxBytes' => self::MAIL_MAX_BYTES,
        ])->layout('components.layouts.app');
    }
}
