<?php

namespace App\Livewire\Concerns;

/**
 * Für Livewire-Komponenten, die Admins und Vereins-Admins bedienen.
 * Welcher Verein bearbeitet werden darf, prüft die Komponente selbst
 * (User::canManageClub()).
 */
trait ClubAdminOnly
{
    public function bootClubAdminOnly(): void
    {
        abort_unless(auth()->user()?->isAnyAdmin(), 403, 'Nur für Admins.');
    }
}
