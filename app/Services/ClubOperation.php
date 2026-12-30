<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Umschaltung „Wer kassiert heute?“: ein Verein allein (eigene
 * Veranstaltung) oder alle gemeinsam.
 *
 * Gesamt-Admins schalten beliebig um. Vereins-Admins nur auf den
 * eigenen Verein und nur, solange keine Bestellung offen ist, damit
 * niemand einem laufenden Fest die Kasse wegschaltet.
 */
class ClubOperation
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function openOrders(): int
    {
        return Order::query()->live()->where('status', Order::STATUS_OPEN)->count();
    }

    /** Darf dieser Benutzer auf diesen Verein (null = gemeinsam) umschalten? */
    public function canSwitch(User $user, ?Club $club): bool
    {
        return $user->isAdmin() || ($club !== null && $user->canManageClub($club));
    }

    public function switchTo(?Club $club, User $user): void
    {
        abort_unless($this->canSwitch($user, $club), 403);

        DB::transaction(function () use ($club, $user): void {
            $clubs = Club::query()->orderBy('id')->lockForUpdate()->get();

            if (! $user->isAdmin() && ($open = $this->openOrders()) > 0) {
                throw new RuntimeException(
                    ($open === 1 ? 'Es ist noch eine Bestellung' : "Es sind noch {$open} Bestellungen")
                    .' offen. Umschalten geht erst, wenn alles abkassiert ist.'
                );
            }

            foreach ($clubs as $row) {
                $row->update(['is_active' => $club === null || $row->is($club)]);
            }

            $this->activityLogger->log(
                ActivityLog::SETTINGS_UPDATED,
                $club === null
                    ? 'Kasse umgeschaltet: alle Vereine gemeinsam'
                    : "Kasse umgeschaltet: nur „{$club->name}“",
                $club,
            );
        });

        Club::flush();
    }
}
