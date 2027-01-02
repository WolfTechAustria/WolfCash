<?php

namespace App\Livewire\Admin\Setup;

use App\Livewire\Admin\Setup\Steps;
use App\Livewire\Concerns\ClubAdminOnly;
use App\Services\SetupProgress;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Einrichtungs-Assistent auf der Übersicht: Hinweiskarte und Popup.
 *
 * Eigene Komponente, damit die laufende Aktualisierung der Übersicht
 * keine Eingaben löscht. Jeder Schritt speichert selbst (Steps\Step) und
 * meldet sich danach mit „setup-advance“.
 */
class Wizard extends Component
{
    use ClubAdminOnly;

    private const COMPONENTS = [
        SetupProgress::RECEIPT => Steps\ReceiptHeader::class,
        SetupProgress::FEATURES => Steps\FeatureSwitches::class,
        SetupProgress::PRINTERS => Steps\Printers::class,
        SetupProgress::PRINTING => Steps\Printing::class,
        SetupProgress::STATIONS => Steps\Stations::class,
        SetupProgress::MENU => Steps\Menu::class,
        SetupProgress::TABLES => Steps\Tables::class,
        SetupProgress::DEVICES => Steps\Devices::class,
        SetupProgress::FINISH => Steps\Finish::class,
    ];

    public bool $open = false;

    public string $step = '';

    #[On('setup-open')]
    public function show(SetupProgress $progress): void
    {
        $this->step = $progress->firstOpen(auth()->user());
        $this->open = true;
    }

    #[On('setup-close')]
    public function close(): void
    {
        $this->open = false;

        // Menü und Kennzahlen können sich geändert haben (z. B. Funktionen)
        $this->redirectRoute('dashboard');
    }

    public function goTo(string $step): void
    {
        abort_unless(in_array($step, $this->order(), true), 404);

        $this->step = $step;
    }

    #[On('setup-advance')]
    public function next(): void
    {
        $this->move(1);
    }

    #[On('setup-back')]
    public function back(): void
    {
        $this->move(-1);
    }

    public function hide(SetupProgress $progress): void
    {
        $progress->hide(auth()->user());
    }

    private function move(int $offset): void
    {
        $order = $this->order();
        $index = (int) array_search($this->step, $order, true) + $offset;

        $this->step = $order[max(0, min(count($order) - 1, $index))];
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        return [...array_keys(app(SetupProgress::class)->steps(auth()->user())), SetupProgress::FINISH];
    }

    public function render(SetupProgress $progress)
    {
        $user = auth()->user();
        $states = $progress->states($user);
        $open = count(array_keys($states, SetupProgress::OPEN, true));

        return view('livewire.admin.setup.wizard', [
            'steps' => [...$progress->steps($user), SetupProgress::FINISH => 'Fertig'],
            'states' => $states,
            'total' => count($states),
            'finished' => count($states) - $open,
            'showCard' => $open > 0 && ! $progress->isHidden($user),
            'component' => $this->open ? self::COMPONENTS[$this->step] : null,
        ]);
    }
}
