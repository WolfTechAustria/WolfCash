<?php

namespace App\Livewire\Admin\DailyClosings;

use App\Mail\DailyClosingMail;
use App\Models\ActivityLog;
use App\Models\Club;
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

    /**
     * PDF/E-Mail für einen Verein ('' = gesamt). Vereins-Benutzer
     * immer ihr eigener Verein.
     */
    public string $clubId = '';

    public function mount(int $dailyClosingId): void
    {
        $this->dailyClosingId = $dailyClosingId;
        $this->recipients = app(MailSettings::class)->recipients();

        if ($club = auth()->user()?->restrictedClub()) {
            $this->clubId = (string) $club->id;
            $this->recipients = $club->email ?: $this->recipients;
        }
    }

    /**
     * Verein gewählt: dessen Kassier-Adresse als Empfänger vorschlagen.
     */
    public function updatedClubId(): void
    {
        $club = $this->club();

        $this->recipients = $club?->email ?: app(MailSettings::class)->recipients();
    }

    private function club(): ?Club
    {
        $restricted = auth()->user()?->restrictedClub();

        if ($restricted) {
            return $restricted;
        }

        return $this->clubId !== '' && Club::ordered()->contains('id', (int) $this->clubId)
            ? Club::resolve($this->clubId)
            : null;
    }

    public function downloadPdf(DailyClosingPdf $pdf): StreamedResponse
    {
        $closing = $this->closing();

        return response()->streamDownload(
            fn () => print($pdf->render($closing, $this->club())),
            $pdf->filename($closing, $this->club()),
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
            $mail->send($addresses, new DailyClosingMail($closing, $this->club()));
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('recipients', 'E-Mail konnte nicht gesendet werden: '.$exception->getMessage());

            return;
        }

        app(ActivityLogger::class)->log(
            ActivityLog::DAILY_CLOSING_SENT,
            'Tagesabschluss '.$closing->business_date->format('d.m.Y')
                .($this->club() ? ' ('.$this->club()->name.')' : '')
                .' per E-Mail an '.implode(', ', $addresses),
            subject: $closing,
            properties: ['recipients' => $addresses, 'club_id' => $this->club()?->id],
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
            // Auswahl nur für Benutzer ohne Verein, ab zwei Vereinen
            'clubs' => ! auth()->user()?->restrictedClub() && Club::isMulti() ? Club::ordered() : collect(),
        ]);
    }
}
