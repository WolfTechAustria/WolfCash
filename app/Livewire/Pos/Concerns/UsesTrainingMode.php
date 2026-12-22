<?php

namespace App\Livewire\Pos\Concerns;

use App\Support\Training;

/**
 * Meldet das bedienende Gerät bei jedem Request für den Trainingsmodus
 * an: Die Kasse sieht dann nur Bestellungen ihres Modus, und neue
 * Buchungen werden entsprechend gekennzeichnet.
 */
trait UsesTrainingMode
{
    public function bootUsesTrainingMode(): void
    {
        Training::enterForRequest();
    }

    public function getTrainingProperty(): bool
    {
        return Training::active();
    }
}
