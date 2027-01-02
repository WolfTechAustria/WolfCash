<?php

namespace App\Livewire\Concerns;

use App\Models\Club;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Umschalter „Speisekarte von“ für Gesamt-Admins: Gruppen, Kategorien,
 * Produkte und Preisaktionen eines Vereins bearbeiten. Ändert nur die
 * eigene Ansicht, nicht wer kassiert (das macht ClubOperation).
 *
 * Die Auswahl liegt in der Sitzung (gilt auf allen vier Seiten) und
 * zusätzlich in der Komponente: Schaltet ein zweiter Tab um, speichert
 * dieser weiterhin für den Verein, den er anzeigt.
 */
trait PicksMenuClub
{
    #[Locked]
    public ?int $menuClubId = null;

    /** Formular und Filter leeren, wenn der Verein wechselt. */
    abstract protected function resetAfterMenuClubChange(): void;

    public function mountPicksMenuClub(): void
    {
        $this->menuClubId = session('menu_club_id');
    }

    public function pickMenuClub(?int $id): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_if($id !== null && ! Club::ordered()->contains('id', $id), 404);

        session(['menu_club_id' => $id]);
        $this->menuClubId = $id;

        $this->resetErrorBag();
        $this->resetAfterMenuClubChange();
    }

    /**
     * Verein, dessen Speisekarte bearbeitet wird (null = alle). Für
     * Vereins-Admins immer der eigene.
     */
    public function menuClub(): ?Club
    {
        $user = auth()->user();

        if (! $user->isAdmin()) {
            return $user->restrictedClub();
        }

        return $this->menuClubId !== null && Club::isMulti()
            ? Club::ordered()->firstWhere('id', $this->menuClubId)
            : null;
    }

    /**
     * Vereine für den Umschalter (leer = kein Umschalter).
     *
     * @return Collection<int, Club>
     */
    public function menuClubs(): Collection
    {
        return Club::isMulti() && auth()->user()->isAdmin() ? Club::ordered() : collect();
    }

    /** Alle Vereine gemischt? Dann steht der Verein überall dabei. */
    public function showsAllMenus(): bool
    {
        return $this->menuClubs()->isNotEmpty() && $this->menuClub() === null;
    }
}
