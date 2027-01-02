<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Services\SetupProgress;
use Livewire\Component;

/**
 * Ein Schritt des Einrichtungs-Assistenten. „Weiter“ speichert, was
 * eingegeben ist, und schaltet erst dann weiter. Schritte nur für
 * Gesamt-Admins nutzen zusätzlich AdminOnly.
 */
abstract class Step extends Component
{
    use ClubAdminOnly;

    abstract protected function key(): string;

    /**
     * Eingaben prüfen und speichern; ungültige Eingaben werfen eine
     * ValidationException und halten den Assistenten an.
     */
    protected function persist(): void {}

    public function next(SetupProgress $progress): void
    {
        $this->persist();

        $progress->confirm($this->key(), auth()->user());
        $this->dispatch('setup-advance');
    }

    public function skip(SetupProgress $progress): void
    {
        $progress->skip($this->key(), auth()->user());
        $this->dispatch('setup-advance');
    }

    /** Offen und damit als „Nicht benötigt“ markierbar? */
    public function isOpen(): bool
    {
        return (app(SetupProgress::class)->states(auth()->user())[$this->key()] ?? null) === SetupProgress::OPEN;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'required' => ':attribute: bitte ausfüllen.',
            'integer' => ':attribute: bitte eine ganze Zahl eingeben.',
            'numeric' => ':attribute: bitte eine Zahl eingeben.',
            'ip' => 'Bitte eine gültige IP-Adresse eingeben, z. B. 192.168.1.50.',
            'in' => ':attribute: bitte einen Eintrag auswählen.',
            'exists' => ':attribute: bitte einen Eintrag auswählen.',
            'min' => ':attribute: mindestens :min.',
            'max.string' => ':attribute: höchstens :max Zeichen.',
            'max.numeric' => ':attribute: höchstens :max.',
        ];
    }
}
