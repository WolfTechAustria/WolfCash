<div>

    @include('livewire.admin.partials.menu-club')

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">
            @if($editingId)
                Produktgruppe bearbeiten
            @else
                Produktgruppen
            @endif
        </h1>
        <p class="mt-1 text-sm text-dim">Oberste Ebene der Speisekarten-Struktur.</p>
    </div>

    <form wire:submit="save" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-surface p-4">

        <div class="flex flex-col gap-1">
            <label class="text-xs font-medium text-dim">Name</label>
            <input
                type="text"
                wire:model="name"
                placeholder="z. B. Speisen"
                class="w-56 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none"
            >
        </div>

        @if($clubs->isNotEmpty())
            <div class="flex flex-col gap-1">
                <label for="groupClub" class="text-xs font-medium text-dim">Verein</label>
                <select
                    id="groupClub"
                    wire:model="clubId"
                    class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                >
                    <option value="">Gemeinsam (alle Vereine)</option>
                    @foreach($clubs as $club)
                        <option value="{{ $club->id }}">{{ $club->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <button type="submit" class="rounded-lg bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
            Speichern
        </button>

    </form>

    @error('delete')
    <div class="mb-4 rounded-lg border border-occupied/40 bg-occupied-soft px-4 py-2.5 text-sm text-occupied">
        {{ $message }}
    </div>
    @enderror

    <p class="mb-2 text-xs text-dim">
        Reihenfolge per Ziehen am Griff (⠿) anpassen.
        @if($user->isClubAdmin())
            Gemeinsame Gruppen kannst du verwenden, aber nur der Gesamt-Admin ändert sie.
        @endif
    </p>

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
            <tr>
                <th class="w-10 px-4 py-3"></th>
                <th class="px-4 py-3 text-left font-medium">Name</th>
                @if($showClub)
                    <th class="px-4 py-3 text-left font-medium">Verein</th>
                @endif
                <th class="px-4 py-3 text-right font-medium">Aktion</th>
            </tr>
            </thead>
            <tbody
                class="divide-y divide-line"
                x-data
                x-init="Sortable.create($el, {
                    handle: '.drag-handle',
                    animation: 150,
                    onEnd: () => $wire.reorder(Array.from($el.children).map(el => el.dataset.id)),
                })"
            >
            @forelse($groups as $group)
                <tr wire:key="group-{{ $group->id }}" data-id="{{ $group->id }}" class="transition hover:bg-surface-2/40">
                    <td class="px-4 py-3 text-dim">
                        <span class="drag-handle cursor-grab select-none text-lg leading-none active:cursor-grabbing">⠿</span>
                    </td>
                    <td class="px-4 py-3 font-medium">{{ $group->name }}</td>
                    @if($showClub)
                        <td class="px-4 py-3 text-dim">{{ $group->club?->name ?? 'Gemeinsam' }}</td>
                    @endif
                    <td class="px-4 py-3 text-right">
                        @if($group->isEditableBy($user))
                        <div class="flex justify-end gap-2">
                            <button
                                wire:click="edit({{ $group->id }})"
                                class="rounded-full border border-line px-3 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                            >
                                Bearbeiten
                            </button>
                            <button
                                wire:click="delete({{ $group->id }})"
                                class="rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                            >
                                Löschen
                            </button>
                        </div>
                        @else
                            <span class="text-xs text-dim">gemeinsam</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $showClub ? 4 : 3 }}" class="px-4 py-8 text-center text-dim">Noch keine Produktgruppen angelegt.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

</div>
