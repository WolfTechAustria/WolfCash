<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Arbeitsplätze" text="Hier kommen die Bestellungen an, zum Beispiel Schank und Küche. Ohne Arbeitsplatz wird für eine Kategorie nichts gedruckt." :skippable="$this->isOpen()">

        @if($stations->isNotEmpty())
            <div>
                <p class="mb-2 text-sm font-medium">Angelegt</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($stations as $station)
                        <span wire:key="station-{{ $station->id }}" class="rounded-full bg-free/15 px-3 py-1 text-sm font-medium text-free">✓ {{ $station->name }}</span>
                    @endforeach
                </div>
            </div>
        @endif

        @if($suggestions)
            <div>
                <p class="mb-2 text-sm font-medium">Vorschläge zum Antippen</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($suggestions as $suggestion)
                        <button type="button" wire:key="suggest-{{ $suggestion }}" wire:click="suggest('{{ $suggestion }}')" wire:loading.attr="disabled" class="rounded-full border border-line px-3 py-1.5 text-sm font-medium transition hover:border-accent hover:text-accent">+ {{ $suggestion }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        <form wire:submit="add" class="flex flex-wrap items-end gap-3">
            <x-setup.field label="Eigener Name" name="name">
                <input id="setup-name" type="text" wire:model="name" placeholder="z. B. Langos-Stand" class="w-56 rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
            </x-setup.field>
            <button type="submit" class="rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Anlegen</button>
        </form>
    </x-setup.step>
</div>
