<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Livewire\Concerns\AdminOnly;
use App\Models\Table;
use App\Services\SetupProgress;
use App\Services\TableCreation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tische auf einmal und stationäre Kassen anlegen.
 */
class Tables extends Step
{
    use AdminOnly;

    public string $from = '';

    public string $to = '';

    public string $register = '';

    public string $notice = '';

    protected function key(): string
    {
        return SetupProgress::TABLES;
    }

    protected function persist(): void
    {
        if (trim($this->from) !== '' || trim($this->to) !== '') {
            $this->addTables();
        }

        if (trim($this->register) !== '') {
            $this->addRegister();
        }
    }

    public function addTables(): void
    {
        $this->validate([
            'from' => ['required', 'integer', 'min:1', 'max:9999'],
            'to' => ['required', 'integer', 'min:1', 'max:9999'],
        ], attributes: ['from' => 'Von', 'to' => 'Bis']);

        $from = (int) $this->from;
        $to = (int) $this->to;

        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'Bis: darf nicht kleiner als „Von“ sein.']);
        }

        if ($to - $from >= TableCreation::MAX_RANGE) {
            throw ValidationException::withMessages(['to' => 'Höchstens '.TableCreation::MAX_RANGE.' Tische auf einmal.']);
        }

        $result = app(TableCreation::class)->createRange($from, $to);

        $this->notice = $result['created'].($result['created'] === 1 ? ' Tisch' : ' Tische').' angelegt.'
            .($result['skipped'] > 0 ? " {$result['skipped']} gab es schon." : '');

        $this->reset(['from', 'to']);
    }

    public function addRegister(): void
    {
        $this->register = trim($this->register);

        $this->validate(
            ['register' => ['required', 'string', 'max:20', Rule::unique('tables', 'number')]],
            ['unique' => 'Diese Bezeichnung gibt es schon.'],
            ['register' => 'Bezeichnung'],
        );

        app(TableCreation::class)->create($this->register, stationary: true);

        $this->notice = "Kassa „{$this->register}“ angelegt.";
        $this->reset('register');
    }

    public function render()
    {
        return view('livewire.admin.setup.steps.tables', [
            'tableCount' => Table::query()->where('is_stationary', false)->count(),
            'registers' => Table::query()->where('is_stationary', true)->orderBy('number')->pluck('number'),
        ]);
    }
}
