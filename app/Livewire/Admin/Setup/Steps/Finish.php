<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Models\Club;
use App\Services\SetupProgress;
use App\Support\Features;

/**
 * Zusammenfassung: Was ist noch offen, was ist noch sinnvoll?
 */
class Finish extends Step
{
    protected function key(): string
    {
        return SetupProgress::FINISH;
    }

    public function close(): void
    {
        $this->dispatch('setup-close');
    }

    /**
     * @return list<array{string, string, string}> Beschriftung, Erklärung, Adresse
     */
    private function suggestions(): array
    {
        $isAdmin = auth()->user()->isAdmin();

        return array_values(array_filter([
            $isAdmin ? ['Benutzer', 'Zugänge für Admins und Mitarbeiter anlegen.', route('admin.users')] : null,
            Features::enabled(Features::CARD_PAYMENT)
                ? ['Kartenterminals', 'SumUp verbinden und Terminals koppeln.', route('admin.card-readers')] : null,
            $isAdmin && Features::enabled(Features::SELF_ORDERING)
                ? ['QR-Tischkarten', 'Für Self Ordering drucken und auf die Tische stellen.', route('admin.tables')] : null,
            Features::enabled(Features::RKSV)
                ? ['RKSV', 'Registrierkasse mit A-Trust einrichten, bevor du kassierst.', route('admin.rksv')] : null,
            $isAdmin ? ['E-Mail', 'Mailserver für Abschlüsse, Einladungen und Passwörter.', route('admin.settings', ['tab' => 'email'])] : null,
            $isAdmin ? ['Datensicherung', 'Nächtliche Sicherung prüfen und die erste anlegen.', route('admin.backups')] : null,
            $isAdmin && Club::isMulti() ? ['Vereine', 'Wer kassiert heute, und wer hat einen eigenen Belegkopf?', route('admin.clubs')] : null,
        ]));
    }

    public function render(SetupProgress $progress)
    {
        $user = auth()->user();

        return view('livewire.admin.setup.steps.finish', [
            'steps' => $progress->steps($user),
            'states' => $progress->states($user),
            'suggestions' => $this->suggestions(),
            'paused' => $user->isClubPaused(),
        ]);
    }
}
