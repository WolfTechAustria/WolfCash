<div>

    <div class="mb-5 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Helfer</h1>
            <p class="mt-1 text-sm text-dim">
                Helfer mit Verpflegungs-Kontingent. An der Kasse über Name, Helferkarte oder einen vorhandenen QR-Code (z. B. Backstage-Karte) buchen.
            </p>
        </div>

        @if($helpers->where('is_active', true)->isNotEmpty())
            <button
                type="button"
                wire:click="downloadCards"
                class="rounded-xl border border-line px-4 py-2 text-sm font-medium text-fg transition hover:border-accent hover:text-accent"
            >
                Alle Helferkarten (PDF)
            </button>
        @endif
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    {{-- Formular --}}
    <form wire:submit="save" class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <p class="mb-4 font-display text-lg font-semibold">
            {{ $editingId ? 'Helfer bearbeiten' : 'Helfer anlegen' }}
        </p>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="helper-name">Name</label>
                <input id="helper-name" type="text" wire:model="name" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                @error('name') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>

            @if($isMulti && $clubs->isNotEmpty())
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="helper-club">Verein</label>
                    <select id="helper-club" wire:model="clubId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                        @foreach($clubs as $club)
                            <option value="{{ $club->id }}">{{ $club->name }}</option>
                        @endforeach
                    </select>
                    @error('clubId') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
            @endif

            <div class="flex flex-col gap-1 md:col-span-2">
                <label class="text-xs font-medium text-dim" for="helper-code">Code</label>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                    <input
                        id="helper-code"
                        type="text"
                        wire:model="code"
                        placeholder="leer = eigene Helferkarte (Code wird erzeugt)"
                        class="flex-1 rounded-lg border border-line bg-surface-2 px-3 py-2 font-mono text-sm focus:border-accent focus:outline-none"
                    >
                    <x-qr-scan-button method="useScannedCode" label="Vorhandenen Code scannen" />
                </div>
                <span class="text-xs text-dim">Für eine Backstage-Karte deren QR-Code scannen (Kamera oder Hand-Scanner ins Feld) oder eintippen.</span>
                @error('code') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="helper-allowance-type">Kontingent</label>
                <select id="helper-allowance-type" wire:model.live="allowanceType" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @foreach(\App\Models\Helper::allowanceLabels() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @if($allowanceType === \App\Models\Helper::ALLOWANCE_AMOUNT)
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="helper-daily">Guthaben pro Tag in €</label>
                    <input id="helper-daily" type="text" inputmode="decimal" wire:model="dailyAllowance" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('dailyAllowance') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
            @endif

            @if($allowanceType === \App\Models\Helper::ALLOWANCE_ITEMS)
                <div class="flex flex-col gap-2 md:col-span-2">
                    <span class="text-xs font-medium text-dim">Stück pro Tag je Produktgruppe (leer = nicht erlaubt)</span>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($groups as $group)
                            <label class="flex items-center justify-between gap-3 rounded-lg bg-surface-2 px-3 py-2 text-sm" wire:key="allowance-group-{{ $group->id }}">
                                <span>{{ $group->name }}</span>
                                <input type="text" inputmode="numeric" wire:model="groupAllowances.{{ $group->id }}" class="w-16 rounded-lg border border-line bg-surface px-2 py-1 text-right tabular-nums focus:border-accent focus:outline-none">
                            </label>
                        @endforeach
                    </div>
                    @error('groupAllowances') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
            @endif

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="helper-note">Notiz</label>
                <input id="helper-note" type="text" wire:model="note" placeholder="z. B. Aufbau, Bar, Security" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
            </div>

            <div class="flex items-end pb-2.5">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="isActive" class="h-4 w-4 rounded border-line bg-surface-2 accent-accent">
                    Aktiv
                </label>
            </div>
        </div>

        <div class="mt-5 flex gap-2">
            <button type="submit" class="rounded-lg bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
                Helfer speichern
            </button>
            @if($editingId)
                <button type="button" wire:click="resetForm" class="rounded-lg border border-line px-4 py-2 text-sm font-medium text-dim">
                    Abbrechen
                </button>
            @endif
        </div>
    </form>

    <input
        type="search"
        wire:model.live.debounce.300ms="search"
        placeholder="Helfer suchen …"
        class="mb-3 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none md:max-w-xs"
    >

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Name</th>
                    @if($isMulti)
                        <th class="px-4 py-3 text-left font-medium">Verein</th>
                    @endif
                    <th class="px-4 py-3 text-left font-medium">Kontingent</th>
                    <th class="px-4 py-3 text-left font-medium">Heute übrig</th>
                    <th class="px-4 py-3 text-left font-medium">Code</th>
                    <th class="px-4 py-3 text-left font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Aktion</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($helpers as $helper)
                    <tr wire:key="helper-{{ $helper->id }}" class="transition hover:bg-surface-2/40">
                        <td class="px-4 py-3 font-medium">
                            {{ $helper->name }}
                            @if($helper->note)
                                <span class="block text-xs font-normal text-dim">{{ $helper->note }}</span>
                            @endif
                        </td>
                        @if($isMulti)
                            <td class="px-4 py-3 text-dim">{{ \App\Models\Club::resolve($helper->club_id)->label() }}</td>
                        @endif
                        <td class="px-4 py-3 text-dim">{{ $allowanceTexts[$helper->id] }}</td>
                        <td class="px-4 py-3 text-dim min-w-40">{{ $remaining[$helper->id] }}</td>
                        <td class="px-4 py-3 font-mono text-xs text-dim">{{ $helper->code }}</td>
                        <td class="px-4 py-3">
                            <button
                                type="button"
                                wire:click="toggleActive({{ $helper->id }})"
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium transition {{ $helper->is_active ? 'bg-free/15 text-free hover:bg-free/25' : 'bg-occupied/15 text-occupied hover:bg-occupied/25' }}"
                            >
                                {{ $helper->is_active ? 'Aktiv' : 'Inaktiv' }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="downloadCards({{ $helper->id }})" class="rounded-lg border border-line px-3 py-1.5 text-xs font-medium text-dim transition hover:border-accent hover:text-accent">
                                    Karte
                                </button>
                                <button type="button" wire:click="edit({{ $helper->id }})" class="rounded-lg border border-line px-3 py-1.5 text-xs font-medium text-dim transition hover:border-accent hover:text-accent">
                                    Bearbeiten
                                </button>
                                <button
                                    type="button"
                                    wire:click="delete({{ $helper->id }})"
                                    wire:confirm="Helfer „{{ $helper->name }}“ löschen? Bisherige Buchungen bleiben im Abschluss erhalten."
                                    class="rounded-lg border border-occupied/40 px-3 py-1.5 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                                >
                                    Löschen
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-dim">Noch keine Helfer angelegt.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
