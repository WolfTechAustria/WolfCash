<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Livewire\Concerns\AdminOnly;
use App\Models\ProductionStation;
use App\Services\SetupProgress;
use Illuminate\Validation\Rule;

/**
 * Arbeitsplätze (Schank, Küche, …), an denen Bestellungen ankommen.
 */
class Stations extends Step
{
    use AdminOnly;

    private const SUGGESTIONS = ['Schank', 'Küche', 'Grill', 'Kaffee & Kuchen', 'Weinbar'];

    public string $name = '';

    protected function key(): string
    {
        return SetupProgress::STATIONS;
    }

    protected function persist(): void
    {
        if (trim($this->name) !== '') {
            $this->add();
        }
    }

    public function suggest(string $name): void
    {
        $this->name = $name;
        $this->add();
    }

    public function add(): void
    {
        $this->name = trim($this->name);

        $this->validate(
            ['name' => ['required', 'string', 'max:255', Rule::unique('production_stations', 'name')]],
            ['unique' => 'Diesen Arbeitsplatz gibt es schon.'],
            ['name' => 'Name'],
        );

        ProductionStation::create(['name' => $this->name]);

        $this->reset('name');
    }

    public function render()
    {
        $stations = ProductionStation::query()->orderBy('name')->get();

        return view('livewire.admin.setup.steps.stations', [
            'stations' => $stations,
            'suggestions' => array_diff(self::SUGGESTIONS, $stations->pluck('name')->all()),
        ]);
    }
}
