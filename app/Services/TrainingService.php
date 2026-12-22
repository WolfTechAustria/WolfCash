<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;

/**
 * Trainingsmodus je Gerät ein-/ausschalten und Trainingsdaten löschen.
 */
class TrainingService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function setMode(Device $device, bool $enabled): void
    {
        if ($device->training_mode === $enabled) {
            return;
        }

        $device->update(['training_mode' => $enabled]);

        $this->activityLogger->log(
            ActivityLog::TRAINING_CHANGED,
            $enabled
                ? "Trainingsmodus für „{$device->name}“ eingeschaltet"
                : "Trainingsmodus für „{$device->name}“ ausgeschaltet",
            $device,
        );
    }

    /**
     * @return array{orders: int, payments: int, amount: float}
     */
    public function summary(): array
    {
        return [
            'orders' => Order::withoutGlobalScopes()->where('is_training', true)->count(),
            'payments' => Payment::query()->where('is_training', true)->count(),
            'amount' => round((float) OrderItem::query()->where('is_training', true)
                ->selectRaw('COALESCE(SUM((quantity - cancelled_quantity) * price), 0) AS total')
                ->value('total'), 2),
        ];
    }

    /**
     * Löscht alle Trainingsbestellungen samt Positionen, Zahlungen,
     * Stornos und Druckaufträgen. RKSV-Trainingsbelege bleiben im DEP.
     */
    public function purge(bool $log = true): int
    {
        $count = Order::withoutGlobalScopes()->where('is_training', true)->count();

        if ($count === 0) {
            return 0;
        }

        // Vorsicht: Positionen und Zahlungen hängen per Cascade an der Bestellung
        Order::withoutGlobalScopes()->where('is_training', true)->delete();
        OrderItem::query()->where('is_training', true)->delete();
        Payment::query()->where('is_training', true)->delete();

        if ($log) {
            $this->activityLogger->log(
                ActivityLog::TRAINING_CHANGED,
                "Trainingsdaten gelöscht ({$count} Bestellungen)",
            );
        }

        return $count;
    }
}
