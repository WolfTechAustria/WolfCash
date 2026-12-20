<?php

namespace App\Livewire\Admin\Events;

use App\Models\ActivityLog;
use App\Models\DailyClosing;
use App\Models\Event;
use App\Services\ActivityLogger;
use Livewire\Component;

/**
 * Veranstaltungen (z. B. Zeltfest Fr–So) mit Zeitraum. Anlegen und
 * Bearbeiten dürfen Admins ohne Vereinszuordnung; ausgewertet wird
 * in den Details aus den Tagesabschlüssen.
 */
class Index extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $note = '';

    public bool $showForm = false;

    public function mount(): void
    {
        $this->resetForm();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() && ! $user->restrictedClub();
    }

    public function create(): void
    {
        abort_unless($this->canManage(), 403);

        $this->resetForm();
        $this->showForm = true;
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->startsOn = today()->toDateString();
        $this->endsOn = today()->toDateString();
        $this->note = '';
        $this->showForm = false;
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        abort_unless($this->canManage(), 403);

        $event = Event::query()->findOrFail($id);

        $this->editingId = $event->id;
        $this->name = $event->name;
        $this->startsOn = $event->starts_on->toDateString();
        $this->endsOn = $event->ends_on->toDateString();
        $this->note = (string) $event->note;
        $this->showForm = true;
        $this->resetErrorBag();
    }

    public function save(ActivityLogger $logger): void
    {
        abort_unless($this->canManage(), 403);

        $this->validate([
            'name' => 'required|string|max:120',
            'startsOn' => 'required|date',
            'endsOn' => 'required|date|after_or_equal:startsOn',
            'note' => 'nullable|string|max:1000',
        ], [
            'endsOn.after_or_equal' => 'Das Ende darf nicht vor dem Beginn liegen.',
        ]);

        $data = [
            'name' => trim($this->name),
            'starts_on' => $this->startsOn,
            'ends_on' => $this->endsOn,
            'note' => trim($this->note) ?: null,
        ];

        $event = $this->editingId
            ? tap(Event::query()->findOrFail($this->editingId))->update($data)
            : Event::create([...$data, 'created_by' => auth()->id()]);

        $logger->log(
            ActivityLog::EVENT_CHANGED,
            ($this->editingId ? 'Veranstaltung geändert: ' : 'Veranstaltung angelegt: ').$event->name.' ('.$event->periodLabel().')',
            $event,
        );

        session()->flash('success', 'Veranstaltung „'.$event->name.'“ gespeichert.');

        $this->resetForm();
    }

    public function delete(int $id, ActivityLogger $logger): void
    {
        abort_unless($this->canManage(), 403);

        $event = Event::query()->findOrFail($id);
        $event->delete();

        $logger->log(ActivityLog::EVENT_CHANGED, 'Veranstaltung gelöscht: '.$event->name, $event);
    }

    public function render()
    {
        $events = Event::query()->orderByDesc('starts_on')->get();

        // Anzahl Abschlüsse je Veranstaltung (Gesamtwerte in den Details)
        $closingDates = DailyClosing::query()
            ->pluck('business_date')
            ->map(fn ($date) => $date->toDateString());

        return view('livewire.admin.events.index', [
            'events' => $events,
            'closedDays' => $events->mapWithKeys(fn (Event $event) => [
                $event->id => $closingDates->filter(fn (string $date) => $date >= $event->starts_on->toDateString() && $date <= $event->ends_on->toDateString())->count(),
            ]),
            'canManage' => $this->canManage(),
        ])->layout('components.layouts.app');
    }
}
