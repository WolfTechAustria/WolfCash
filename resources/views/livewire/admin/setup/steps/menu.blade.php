<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Speisekarte" text="Zuerst eine Kategorie anlegen, dann die Produkte dazu. Den Rest kannst du später unter Produkte ergänzen." :skippable="$this->isOpen()">

        @include('livewire.admin.partials.menu-club')

        @if($stations->isEmpty() && $needsStations)
            <p class="rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-2.5 text-sm text-occupied">
                Es gibt noch keinen Arbeitsplatz. {{ $isAdmin ? 'Lege ihn im vorigen Schritt an' : 'Bitte einen Gesamt-Admin, ihn anzulegen' }}, sonst werden keine Bons gedruckt.
            </p>
        @endif

        @if($incomplete->isNotEmpty())
            <div class="rounded-xl border border-accent/40 p-4">
                <p class="text-sm font-medium">Hier fehlt noch etwas</p>
                <ul class="mt-2 space-y-2">
                    @foreach($incomplete as $category)
                        <li wire:key="incomplete-{{ $category->id }}" class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="min-w-32 flex-1 font-medium">{{ $category->name }}</span>
                            @if($category->tax_rate === null)
                                <select aria-label="Steuersatz für {{ $category->name }}" x-on:change="$wire.complete({{ $category->id }}, 'tax_rate', $event.target.value)" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                                    <option value="">Steuersatz wählen</option>
                                    @foreach($taxRates as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            @endif
                            @if($category->production_station_id === null && $stations->isNotEmpty())
                                <select aria-label="Arbeitsplatz für {{ $category->name }}" x-on:change="$wire.complete({{ $category->id }}, 'production_station_id', $event.target.value)" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                                    <option value="">Arbeitsplatz wählen</option>
                                    @foreach($stations as $station)<option value="{{ $station->id }}">{{ $station->name }}</option>@endforeach
                                </select>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($categories->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                @foreach($categories as $category)
                    <span wire:key="category-{{ $category->id }}" class="rounded-full bg-surface-2 px-3 py-1 text-sm">
                        <span class="font-medium">{{ $category->name }}</span>
                        <span class="text-dim">{{ $category->products_count }} {{ $category->products_count === 1 ? 'Produkt' : 'Produkte' }}{{ $category->productionStation ? ' · '.$category->productionStation->name : '' }}</span>
                    </span>
                @endforeach
            </div>
        @endif

        <form wire:submit="addCategory" class="rounded-xl bg-surface-2/60 p-4">
            <p class="mb-2 text-sm font-medium">Neue Kategorie</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-setup.field label="Kategorie" name="categoryName">
                    <input id="setup-categoryName" type="text" wire:model="categoryName" placeholder="z. B. Bier" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <x-setup.field label="Gruppe" name="groupId">
                    <select id="setup-groupId" wire:model.live="groupId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        @foreach($groups as $group)<option value="{{ $group->id }}">{{ $group->name }}</option>@endforeach
                        <option value="">+ Neue Gruppe</option>
                    </select>
                </x-setup.field>
                @if($groupId === '')
                    <x-setup.field label="Neue Gruppe" name="groupName">
                        <input id="setup-groupName" type="text" wire:model="groupName" placeholder="z. B. Getränke" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    </x-setup.field>
                @endif
                <x-setup.field label="Steuersatz" name="taxRate">
                    <select id="setup-taxRate" wire:model="taxRate" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        <option value="">Bitte wählen</option>
                        @foreach($taxRates as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                </x-setup.field>
                <x-setup.field label="Arbeitsplatz" name="stationId">
                    <select id="setup-stationId" wire:model="stationId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        <option value="">kein Arbeitsplatz (kein Bon)</option>
                        @foreach($stations as $station)<option value="{{ $station->id }}">{{ $station->name }}</option>@endforeach
                    </select>
                </x-setup.field>
                <x-setup.field label="Bon-Drucker" name="printerId">
                    <select id="setup-printerId" wire:model="printerId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        <option value="">kein Drucker (nur Küchenmonitor)</option>
                        @foreach($printers as $printer)<option value="{{ $printer->id }}">{{ $printer->name }}</option>@endforeach
                    </select>
                </x-setup.field>
            </div>
            <button type="submit" class="mt-3 rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Kategorie anlegen</button>
        </form>

        @if($categories->isNotEmpty())
            <form wire:submit="addProducts" class="rounded-xl bg-surface-2/60 p-4">
                <p class="mb-2 text-sm font-medium">Neue Produkte</p>
                <x-setup.field label="In Kategorie" name="productCategoryId" class="mb-3">
                    <select id="setup-productCategoryId" wire:model="productCategoryId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                        @foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                    </select>
                </x-setup.field>
                <div class="space-y-2">
                    @foreach($rows as $index => $row)
                        <div wire:key="row-{{ $index }}">
                            <div class="flex gap-2">
                                <input type="text" wire:model="rows.{{ $index }}.name" aria-label="Produkt {{ $index + 1 }}" placeholder="Produkt" class="min-w-0 flex-1 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                                <input type="text" inputmode="decimal" wire:model="rows.{{ $index }}.price" aria-label="Preis {{ $index + 1 }} in Euro" placeholder="Preis €" class="w-24 text-right rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                            </div>
                            @error("rows.$index.name")<span class="text-xs text-occupied">{{ $message }}</span>@enderror
                            @error("rows.$index.price")<span class="text-xs text-occupied">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                </div>
                @error('rows')<p class="mt-1 text-xs text-occupied">{{ $message }}</p>@enderror
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="submit" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Produkte anlegen</button>
                    <button type="button" wire:click="addRow" class="px-3 py-2 text-sm font-medium text-dim hover:text-fg">+ Zeile</button>
                </div>
            </form>
        @endif
    </x-setup.step>
</div>
