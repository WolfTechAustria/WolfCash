<div>

    @include('livewire.admin.partials.menu-club')

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Preisaktionen</h1>
        <p class="mt-1 text-sm text-dim">
            Zeitgesteuerte Preise, z. B. Happy Hour. Während eine Aktion läuft, rechnen Kasse und Self Order automatisch mit dem Aktionspreis.
        </p>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    {{-- Formular --}}
    <form wire:submit="save" class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <p class="mb-4 font-display text-lg font-semibold">
            {{ $editingId ? 'Preisaktion bearbeiten' : 'Preisaktion anlegen' }}
        </p>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="flex flex-col gap-1 md:col-span-2">
                <label class="text-xs font-medium text-dim" for="promotion-name">Name</label>
                <input id="promotion-name" type="text" wire:model="name" placeholder="z. B. Happy Hour" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                @error('name') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>

            <div class="flex flex-col gap-1 md:col-span-2">
                <span class="text-xs font-medium text-dim">Wochentage</span>
                <div class="flex flex-wrap gap-2">
                    @foreach(\App\Models\PricePromotion::weekdayLabels() as $day => $label)
                        <label class="cursor-pointer">
                            <input type="checkbox" wire:model="weekdays" value="{{ $day }}" class="peer sr-only">
                            <span class="inline-block min-w-11 rounded-lg border border-line px-3 py-1.5 text-center text-sm font-medium text-dim transition peer-checked:border-accent peer-checked:bg-accent/10 peer-checked:text-accent">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('weekdays') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="promotion-from">Von (Uhrzeit)</label>
                    <input id="promotion-from" type="time" wire:model="startsTime" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('startsTime') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="promotion-to">Bis (Uhrzeit)</label>
                    <input id="promotion-to" type="time" wire:model="endsTime" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('endsTime') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
                <p class="col-span-2 text-xs text-dim">Über Mitternacht geht auch (z. B. 22:00–02:00). Gleiche Uhrzeit = ganztägig.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="promotion-valid-from">Gültig ab (optional)</label>
                    <input id="promotion-valid-from" type="date" wire:model="validFrom" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-dim" for="promotion-valid-until">Gültig bis (optional)</label>
                    <input id="promotion-valid-until" type="date" wire:model="validUntil" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @error('validUntil') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="promotion-type">Art</label>
                <select id="promotion-type" wire:model.live="type" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    <option value="price">Fester Aktionspreis</option>
                    <option value="percent">Nachlass in %</option>
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="promotion-value">{{ $type === 'percent' ? 'Nachlass in %' : 'Aktionspreis in €' }}</label>
                <input id="promotion-value" type="text" inputmode="decimal" wire:model="value" placeholder="{{ $type === 'percent' ? 'z. B. 20' : 'z. B. 3,50' }}" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                @error('value') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="promotion-categories">Ganze Kategorien</label>
                <select id="promotion-categories" multiple size="6" wire:model="categoryIds" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @foreach($categoryOptions as $category)
                        <option value="{{ $category->id }}">{{ $category->group?->name ? $category->group->name.' → ' : '' }}{{ $category->name }}@if($this->showsAllMenus()) ({{ \App\Models\Club::resolve($category->club_id)->label() }})@endif</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs font-medium text-dim" for="promotion-products">Einzelne Produkte</label>
                <select id="promotion-products" multiple size="6" wire:model="productIds" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none">
                    @foreach($productOptions as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} ({{ number_format((float) $product->price, 2, ',', '.') }} €)@if($this->showsAllMenus()) ({{ \App\Models\Club::resolve($product->category?->club_id)->label() }})@endif</option>
                    @endforeach
                </select>
                @error('productIds') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
            </div>
            <p class="text-xs text-dim md:col-span-2">Mehrfachauswahl mit Strg bzw. Cmd. Gelten mehrere Aktionen für ein Produkt, zählt der günstigste Preis; teurer als der Normalpreis wird es nie. Pfandartikel sind ausgenommen.</p>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="isActive" class="rounded border-line">
                Aktiv
            </label>
        </div>

        <div class="mt-5 flex flex-wrap gap-2">
            <button type="submit" class="rounded-xl bg-accent px-5 py-2.5 text-sm font-semibold text-accent-ink">
                Preisaktion speichern
            </button>
            @if($editingId)
                <button type="button" wire:click="resetForm" class="rounded-xl border border-line px-5 py-2.5 text-sm font-medium text-fg">
                    Abbrechen
                </button>
            @endif
        </div>
    </form>

    {{-- Liste --}}
    <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Name</th>
                    <th class="px-4 py-3 text-left font-medium">Zeitraum</th>
                    <th class="px-4 py-3 text-left font-medium">Preis</th>
                    <th class="px-4 py-3 text-left font-medium">Gilt für</th>
                    <th class="px-4 py-3 text-left font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Aktion</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($promotions as $promotion)
                    <tr wire:key="promotion-{{ $promotion->id }}">
                        <td class="px-4 py-3 font-medium">{{ $promotion->name }}</td>
                        <td class="px-4 py-3 text-dim">{{ $promotion->scheduleLabel() }}</td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">{{ $promotion->valueLabel() }}</td>
                        <td class="px-4 py-3 text-dim">
                            {{ $promotion->categories->pluck('name')->map(fn ($name) => 'Kategorie '.$name)->merge($promotion->products->pluck('name'))->implode(', ') }}
                        </td>
                        <td class="px-4 py-3">
                            <button type="button" wire:click="toggleActive({{ $promotion->id }})" class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium
                                {{ match ($statuses[$promotion->id]) {
                                    'running' => 'bg-free/15 text-free',
                                    'planned' => 'bg-accent/10 text-accent',
                                    default => 'bg-surface-2 text-dim',
                                } }}">
                                {{ match ($statuses[$promotion->id]) {
                                    'running' => 'Läuft gerade',
                                    'planned' => 'Geplant',
                                    'expired' => 'Abgelaufen',
                                    default => 'Inaktiv',
                                } }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button type="button" wire:click="edit({{ $promotion->id }})" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-fg">Bearbeiten</button>
                            <button type="button" wire:click="delete({{ $promotion->id }})" wire:confirm="Preisaktion „{{ $promotion->name }}“ löschen? Bisherige Verkäufe behalten ihren Preis." class="rounded-lg border border-occupied/40 px-2.5 py-1 text-xs font-medium text-occupied">Löschen</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-dim">Noch keine Preisaktionen angelegt.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
