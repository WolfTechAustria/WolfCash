<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Tische & Kassen" text="Kellner buchen auf Tische. Eine stationäre Kassa ist ein fester Verkaufsplatz ohne Tisch, zum Beispiel die Bonkassa." :skippable="$this->isOpen()">

        <p class="text-sm">
            Angelegt: <span class="font-medium">{{ $tableCount }} {{ $tableCount === 1 ? 'Tisch' : 'Tische' }}</span>@if($registers->isNotEmpty()), stationäre Kassen: <span class="font-medium">{{ $registers->join(', ') }}</span>@endif
        </p>

        @if($notice !== '')
            <p class="rounded-xl border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free" role="status">{{ $notice }}</p>
        @endif

        <form wire:submit="addTables" class="rounded-xl bg-surface-2/60 p-4">
            <p class="mb-2 text-sm font-medium">Tische anlegen</p>
            <div class="flex flex-wrap items-start gap-3">
                <x-setup.field label="Von Nummer" name="from">
                    <input id="setup-from" type="number" min="1" wire:model="from" placeholder="1" class="w-28 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <x-setup.field label="Bis Nummer" name="to">
                    <input id="setup-to" type="number" min="1" wire:model="to" placeholder="20" class="w-28 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <button type="submit" class="mt-5 rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Anlegen</button>
            </div>
            <p class="mt-2 text-xs text-dim">Nummern, die es schon gibt, bleiben unverändert.</p>
        </form>

        <form wire:submit="addRegister" class="rounded-xl bg-surface-2/60 p-4">
            <p class="mb-2 text-sm font-medium">Stationäre Kassa anlegen</p>
            <div class="flex flex-wrap items-start gap-3">
                <x-setup.field label="Bezeichnung" name="register">
                    <input id="setup-register" type="text" wire:model="register" maxlength="20" placeholder="z. B. Bonkassa" class="w-56 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <button type="submit" class="mt-5 rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Anlegen</button>
            </div>
        </form>
    </x-setup.step>
</div>
