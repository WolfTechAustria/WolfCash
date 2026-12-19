<?php

namespace App\Livewire\Admin\DailyClosings;

use App\Mail\DailyClosingMail;
use App\Models\ActivityLog;
use App\Models\DailyClosing;
use App\Services\ActivityLogger;
use App\Services\DailyClosingPdf;
use App\Services\MailSettings;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * „PDF herunterladen“ und „Per E-Mail senden“ für einen Tagesabschluss
 * (Tagesübersicht und Abschluss-Details). Die E-Mail ist vor allem für
 * die Kasse mit Bildschirm (Kiosk) gedacht, wo ein Download im Browser
 * nicht erreichbar ist.
 */
class Actions extends Component
{
    public int $dailyClosingId;

    public bool $showMailForm = false;

    public string $recipients = '';

    public function mount(int $dailyClosingId): void
    {
        $this->dailyClosingId = $dailyClosingId;
        $this->recipients = app(MailSettings::class)->recipients();
    }

    public function downloadPdf(DailyClosingPdf $pdf): StreamedResponse
    {
        $closing = $this->closing();

        return response()->streamDownload(
            fn () => print($pdf->render($closing)),
            $pdf->filename($closing),
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function toggleMailForm(): void
    {
        $this->resetErrorBag();
        $this->showMailForm = ! $this->showMailForm;
    }

    public function send(MailSettings $mail): void
    {
        $this->resetErrorBag();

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

        $closing = $this->closing();

        try {
            $mail->send($addresses, new DailyClosingMail($closing));
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('recipients', 'E-Mail konnte nicht gesendet werden: '.$exception->getMessage());

            return;
        }

        app(ActivityLogger::class)->log(
            ActivityLog::DAILY_CLOSING_SENT,
            'Tagesabschluss '.$closing->business_date->format('d.m.Y').' per E-Mail an '.implode(', ', $addresses),
            subject: $closing,
            properties: ['recipients' => $addresses],
        );

        $this->showMailForm = false;
        session()->flash('dailyClosingMailSent', 'Tagesabschluss wurde an '.implode(', ', $addresses).' gesendet.');
    }

    private function closing(): DailyClosing
    {
        return DailyClosing::query()->findOrFail($this->dailyClosingId);
    }

    public function render(MailSettings $mail)
    {
        return view('livewire.admin.daily-closings.actions', [
            'mailConfigured' => $mail->isConfigured(),
        ]);
    }
}
