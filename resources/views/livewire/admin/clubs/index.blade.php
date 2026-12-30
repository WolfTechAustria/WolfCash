<div>

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Vereine</h1>
            <p class="mt-1 text-sm text-dim">
                Nutzen mehrere Vereine das System, gehört jeder Umsatz dem Verein seiner Kategorie.
                Kassiert wird für den Verein des Geräts, des Kartenterminals oder des Tisches – die Differenz
                weist der Tagesabschluss als Verrechnung aus.
            </p>
        </div>

        @if($canCreate && ! $showForm)
            <button
                type="button"
                wire:click="create"
                class="rounded-lg bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong"
            >
                Verein anlegen
            </button>
        @endif
    </div>

    @if($isMulti)
        <div class="mb-5 rounded-2xl border border-accent/40 bg-accent/10 px-4 py-3 text-sm">
            @if($single)
                <p class="font-semibold">Eigene Veranstaltung: {{ $single->name }}</p>
                <p class="mt-1 text-dim">
                    Kasse und Self Order zeigen nur die Artikel dieses Vereins, und alle Geräte, Terminals und
                    Online-Zahlungen kassieren für ihn.
                </p>
            @else
                <p class="font-semibold">Gemeinsame Veranstaltung: {{ $active->pluck('name')->implode(', ') }}</p>
                <p class="mt-1 text-dim">
                    Kasse und Self Order zeigen die Artikel aller aktiven Vereine. Kassiert wird für den Verein des
                    Geräts, Terminals bzw. Tisches; der Tagesabschluss weist die Verrechnung aus.
                </p>
            @endif

            @php
                // Vereins-Admins schalten nur auf den eigenen Verein um
                $switches = $clubs->map(fn ($club) => [
                    'id' => $club->id,
                    'label' => 'Nur '.$club->label(),
                    'current' => (bool) $single?->is($club),
                ]);

                if ($canCreate) {
                    $switches->push(['id' => null, 'label' => 'Alle gemeinsam', 'current' => $active->count() === $clubs->count()]);
                }
            @endphp

            <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-dim">Wer kassiert?</p>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach($switches as $switch)
                    <button
                        type="button"
                        wire:key="switch-{{ $switch['id'] ?? 'all' }}"
                        wire:click="switchTo({{ $switch['id'] ?? 'null' }})"
                        wire:confirm="Kasse umschalten: {{ $switch['label'] }}?{{ $canCreate && $openOrders > 0 ? ' Achtung: Noch offene Bestellungen: '.$openOrders.'. Besser zuerst abkassieren.' : '' }}"
                        @disabled($switch['current'])
                        aria-pressed="{{ $switch['current'] ? 'true' : 'false' }}"
                        class="rounded-lg border px-4 py-2 text-sm font-semibold transition {{ $switch['current'] ? 'border-accent bg-accent text-accent-ink' : 'border-line bg-surface hover:border-accent hover:text-accent' }}"
                    >
                        {{ $switch['label'] }}
                    </button>
                @endforeach
            </div>
            @error('switch') <p class="mt-2 text-sm font-medium text-occupied">{{ $message }}</p> @enderror
            <p class="mt-3 text-xs text-dim">
                Kassiert ein Verein allein, sind Kasse und Küchenmonitor für die Anmeldungen der anderen Vereine gesperrt.
                Umsätze und Produkte sieht jeder Verein immer nur von sich selbst.
            </p>
        </div>
    @endif

    @if(session('clubSaved'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">{{ session('clubSaved') }}</div>
    @endif

    @if($showForm)
        <form wire:submit="save" class="mb-6 rounded-2xl border border-line bg-surface p-5">
            <h2 class="font-display text-lg font-semibold">{{ $editingId ? 'Verein bearbeiten' : 'Neuer Verein' }}</h2>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <label for="club-name" class="text-xs font-medium text-dim">Name</label>
                    <input id="club-name" type="text" wire:model="name" maxlength="120" placeholder="z. B. Freiwillige Feuerwehr Musterdorf"
                           class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    @error('name') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="club-short" class="text-xs font-medium text-dim">Kurzname</label>
                    <input id="club-short" type="text" wire:model="shortName" maxlength="30" placeholder="z. B. FF"
                           class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    @error('shortName') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="club-color" class="text-xs font-medium text-dim">Farbe</label>
                    <div class="flex items-center gap-2">
                        <input id="club-color" type="color" wire:model.live="color"
                               class="h-9 rounded-lg border border-line bg-surface-2 p-1">
                        @if($color !== '')
                            <button type="button" wire:click="$set('color', '')" class="text-xs text-dim underline decoration-dotted hover:text-accent">keine Farbe</button>
                        @endif
                    </div>
                    @error('color') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="club-email" class="text-xs font-medium text-dim">E-Mail des Kassiers</label>
                    <input id="club-email" type="text" wire:model="email" placeholder="kassier@verein.at"
                           class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    <span class="text-xs text-dim">Wird beim Versenden des Tagesabschlusses zur Auswahl angeboten. Mehrere mit Komma trennen.</span>
                    @error('email') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1 sm:col-span-2">
                    <label for="club-receipt-title" class="text-xs font-medium text-dim">Belegkopf – Überschrift</label>
                    <input id="club-receipt-title" type="text" wire:model="receiptTitle" maxlength="255" placeholder="leer = aus den Einstellungen"
                           class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    @error('receiptTitle') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-1 sm:col-span-2">
                    <label for="club-receipt-intro" class="text-xs font-medium text-dim">Belegkopf – Vortext</label>
                    <textarea id="club-receipt-intro" wire:model="receiptIntro" rows="3" maxlength="1000" placeholder="z. B. Adresse, UID-Nummer"
                              class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm outline-none transition focus:border-accent"></textarea>
                    <span class="text-xs text-dim">Gedruckt auf Zahlungsbelegen, die dieser Verein kassiert. Leer = Überschrift und Vortext aus den Einstellungen.</span>
                    @error('receiptIntro') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-col gap-2 rounded-xl border border-line p-3 sm:col-span-2">
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" wire:model.live="vatLiable" class="h-4 w-4 rounded border-line bg-surface-2 accent-accent">
                        Umsatzsteuer ausweisen
                    </label>
                    <span class="text-xs text-dim">Belege zeigen dann je Position den Steuersatz und eine Aufstellung mit Netto, USt und Brutto; Berichte zeigen den Umsatz je Steuersatz. Aus lassen, wenn der Verein keine Umsatzsteuer abführt (im Zweifel den Steuerberater fragen).</span>

                    @if($vatLiable)
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-1">
                                <label for="club-vat-id" class="text-xs font-medium text-dim">UID-Nummer</label>
                                <input id="club-vat-id" type="text" wire:model="vatId" maxlength="30" placeholder="z. B. ATU12345678"
                                       class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm outline-none transition focus:border-accent">
                                @error('vatId') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                            </div>
                            <div class="flex flex-col gap-1">
                                <label for="club-address" class="text-xs font-medium text-dim">Anschrift</label>
                                <textarea id="club-address" wire:model="address" rows="2" maxlength="500" placeholder="Straße Nr.&#10;PLZ Ort"
                                          class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm outline-none transition focus:border-accent"></textarea>
                                @error('address') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <span class="text-xs text-dim">Anschrift und UID-Nummer stehen oben auf dem Beleg. Steht beides schon im Vortext, hier leer lassen.</span>
                    @endif
                </div>
            </div>

            <div class="mt-5 flex gap-2">
                <button type="submit" class="rounded-lg bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
                    Speichern
                </button>
                <button type="button" wire:click="cancel" class="rounded-lg border border-line px-5 py-2 text-sm font-medium text-dim transition hover:border-accent hover:text-accent">
                    Abbrechen
                </button>
            </div>
        </form>
    @endif

    @error('delete')
    <div class="mb-4 rounded-lg border border-occupied/40 bg-occupied-soft px-4 py-2.5 text-sm text-occupied">
        {{ $message }}
    </div>
    @enderror

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
            <tr>
                <th class="px-4 py-3 text-left font-medium">Verein</th>
                @if($isMulti)
                    <th class="px-4 py-3 text-left font-medium">An der Kasse</th>
                @endif
                <th class="px-4 py-3 text-left font-medium">E-Mail</th>
                <th class="px-4 py-3 text-left font-medium">Belegkopf</th>
                <th class="px-4 py-3 text-right font-medium">Aktion</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-line">
            @foreach($clubs as $club)
                <tr wire:key="club-{{ $club->id }}" class="transition hover:bg-surface-2/40">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span class="inline-block size-3 rounded-full border border-line" @if($club->color) style="background-color: {{ $club->color }}" @endif></span>
                            <span class="font-medium">{{ $club->name }}</span>
                            @if($club->short_name)
                                <span class="text-xs text-dim">({{ $club->short_name }})</span>
                            @endif
                            @if($club->is_default)
                                <span class="rounded-full bg-surface-2 px-2 py-0.5 text-xs text-dim">Standard</span>
                            @endif
                        </div>
                    </td>
                    @if($isMulti)
                        <td class="px-4 py-3">
                            {{-- einzeln schalten erst ab drei Vereinen sinnvoll --}}
                            @if($canCreate && $clubs->count() > 2)
                                <button
                                    type="button"
                                    wire:click="toggleActive({{ $club->id }})"
                                    class="rounded-full border px-3 py-1 text-xs font-medium transition {{ $club->is_active ? 'border-free/40 bg-free-soft text-free' : 'border-line text-dim hover:border-accent hover:text-accent' }}"
                                >
                                    {{ $club->is_active ? 'Aktiv' : 'Pausiert' }}
                                </button>
                            @else
                                <span class="text-xs {{ $club->is_active ? 'text-free' : 'text-dim' }}">{{ $club->is_active ? 'Aktiv' : 'Pausiert' }}</span>
                            @endif
                        </td>
                    @endif
                    <td class="px-4 py-3 text-dim">{{ $club->email ?: '–' }}</td>
                    <td class="px-4 py-3 text-dim">
                        {{ $club->receipt_title ?: 'aus den Einstellungen' }}
                        @if($club->vat_liable)
                            <span class="block text-xs">mit Umsatzsteuer{{ $club->vat_id ? ' · '.$club->vat_id : '' }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex justify-end gap-2">
                            @if(\App\Support\Features::enabled(\App\Support\Features::CARD_PAYMENT))
                                <a
                                    href="{{ route('admin.card-readers', ['club' => $club->id]) }}"
                                    class="rounded-full border border-line px-3 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                                >
                                    SumUp
                                </a>
                            @endif
                            <button
                                type="button"
                                wire:click="edit({{ $club->id }})"
                                class="rounded-full border border-line px-3 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                            >
                                Bearbeiten
                            </button>
                            @if($canCreate && ! $club->is_default)
                                <button
                                    type="button"
                                    wire:click="delete({{ $club->id }})"
                                    wire:confirm="Verein „{{ $club->name }}“ löschen?"
                                    class="rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                                >
                                    Löschen
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if($canCreate && $clubs->count() === 1)
        <p class="mt-4 text-sm text-dim">
            Solange nur ein Verein angelegt ist, bleibt die Kasse unverändert – Vereinsauswahl, Abschnitte je Verein
            und die Verrechnung erscheinen erst ab dem zweiten Verein.
        </p>
    @endif

</div>
