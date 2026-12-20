<?php

namespace App\Livewire\Admin\Events;

use App\Mail\EventReportMail;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Event;
use App\Services\ActivityLogger;
use App\Services\EventReport;
use App\Services\EventReportPdf;
use App\Services\MailSettings;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Gesamtauswertung einer Veranstaltung mit PDF und E-Mail.
 * Vereins-Benutzer sehen immer nur ihren Verein.
 */
class Show extends Component
{
    public Event $event;

    /** Auswertung für einen Verein ('' = gesamt). */
    public string $clubId = '';

    public bool $showMailForm = false;

    public string $recipients = '';

    public function mount(Event $event): void
    {
        $this->event = $event;
        $this->recipients = app(MailSettings::class)->recipients();

        if ($club = auth()->user()?->restrictedClub()) {
            $this->clubId = (string) $club->id;
            $this->recipients = $club->email ?: $this->recipients;
        }
    }

    public function updatedClubId(): void
    {
        $this->recipients = $this->club()?->email ?: app(MailSettings::class)->recipients();
    }

    private function club(): ?Club
    {
        if ($restricted = auth()->user()?->restrictedClub()) {
            return $restricted;
        }

        return $this->clubId !== '' && Club::ordered()->contains('id', (int) $this->clubId)
            ? Club::resolve($this->clubId)
            : null;
    }

    public function downloadPdf(EventReportPdf $pdf): StreamedResponse
    {
        return response()->streamDownload(
            fn () => print($pdf->render($this->event, $this->club())),
            $pdf->filename($this->event, $this->club()),
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function toggleMailForm(): void
    {
        $this->resetErrorBag();
        $this->showMailForm = ! $this->showMailForm;
    }

    public function send(MailSettings $mail, ActivityLogger $logger): void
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

        try {
            $mail->send($addresses, new EventReportMail($this->event, $this->club()));
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('recipients', 'E-Mail konnte nicht gesendet werden: '.$exception->getMessage());

            return;
        }

        $logger->log(
            ActivityLog::EVENT_REPORT_SENT,
            'Veranstaltung „'.$this->event->name.'“'.($this->club() ? ' ('.$this->club()->name.')' : '').' per E-Mail an '.implode(', ', $addresses),
            $this->event,
            ['recipients' => $addresses, 'club_id' => $this->club()?->id],
        );

        $this->showMailForm = false;
        session()->flash('success', 'Auswertung wurde an '.implode(', ', $addresses).' gesendet.');
    }

    public function render(EventReport $report, MailSettings $mail)
    {
        return view('livewire.admin.events.show', [
            ...$report->build($this->event, $this->club()),
            'mailConfigured' => $mail->isConfigured(),
            'clubs' => ! auth()->user()?->restrictedClub() && Club::isMulti() ? Club::ordered() : collect(),
        ])->layout('components.layouts.app');
    }
}
