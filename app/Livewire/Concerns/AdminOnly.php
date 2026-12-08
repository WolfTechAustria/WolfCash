<?php

namespace App\Livewire\Concerns;

/**
 * Für Livewire-Komponenten, die nur Admins bedienen dürfen. Greift bei
 * jedem Request der Komponente (auch bei direkten Livewire-Aufrufen),
 * nicht nur beim Seitenaufruf über die Route.
 */
trait AdminOnly
{
    public function bootAdminOnly(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'Nur für Admins.');
    }
}
