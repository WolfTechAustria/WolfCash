<div>

    <div class="mb-5 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Veranstaltungen</h1>
            <p class="mt-1 text-sm text-dim">
                Fest über mehrere Tage: die Gesamtauswertung fasst alle Tagesabschlüsse im Zeitraum zusammen.
            </p>
        </div>

        @if($canManage && ! $showForm)
            <button type="button" wire:click="create" class="rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink">
                Veranstaltung anlegen
            </button>
        @endif
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    @if($showForm)
        <form wire:submit="save" class="mb-6 rounded-2xl border border-line bg-surface p-5">
            <p class="mb-4 font-display text-lg font-semibold">
                {{ $editingId ? 'Veranstaltung bearbeiten' : 'Veranstaltung anlegen' }}
            </p>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="event-name">Name</label>
                    <input id="event-name" type="text" wire:model="name" placeholder="z. B. Zeltfest 2026" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('name') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="event-start">Erster Tag</label>
                    <input id="event-start" type="date" wire:model="startsOn" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('startsOn') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="event-end">Letzter Tag</label>
                    <input id="event-end" type="date" wire:model="endsOn" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('endsOn') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
                <div class="flex flex-col gap-1 md:col-span-3">
                    <label class="text-xs font-medium text-dim" for="event-note">Notiz (optional)</label>
                    <input id="event-note" type="text" wire:model="note" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                </div>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
                <button type="submit" class="rounded-xl bg-accent px-5 py-2.5 text-sm font-semibold text-accent-ink">Veranstaltung speichern</button>
                <button type="button" wire:click="resetForm" class="rounded-xl border border-line px-5 py-2.5 text-sm font-medium text-fg">Abbrechen</button>
            </div>
        </form>
    @endif

    <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Veranstaltung</th>
                    <th class="px-4 py-3 text-left font-medium">Zeitraum</th>
                    <th class="px-4 py-3 text-left font-medium">Abgeschlossen</th>
                    <th class="px-4 py-3 text-right font-medium">Aktion</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($events as $event)
                    @php($totalDays = $event->starts_on->diffInDays($event->ends_on) + 1)
                    <tr wire:key="event-{{ $event->id }}">
                        <td class="px-4 py-3 font-medium">
                            {{ $event->name }}
                            @if($event->note)
                                <span class="block text-xs font-normal text-dim">{{ $event->note }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-dim">{{ $event->periodLabel() }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="{{ $closedDays[$event->id] >= $totalDays ? 'text-free' : 'text-dim' }}">{{ $closedDays[$event->id] }} von {{ (int) $totalDays }} Tagen</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.events.show', $event) }}" class="rounded-lg bg-accent px-2.5 py-1 text-xs font-semibold text-accent-ink">Auswertung</a>
                            @if($canManage)
                                <button type="button" wire:click="edit({{ $event->id }})" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-fg">Bearbeiten</button>
                                <button type="button" wire:click="delete({{ $event->id }})" wire:confirm="Veranstaltung „{{ $event->name }}“ löschen? Die Tagesabschlüsse bleiben erhalten." class="rounded-lg border border-occupied/40 px-2.5 py-1 text-xs font-medium text-occupied">Löschen</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-8 text-center text-dim">Noch keine Veranstaltungen angelegt.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
