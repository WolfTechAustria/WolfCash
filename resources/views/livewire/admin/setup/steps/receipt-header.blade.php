<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Belegkopf" text="Steht oben auf jedem Zahlungsbeleg, meist der Name des Vereins und die Adresse." first :skippable="$this->isOpen()">

        @if($isMulti)
            <p class="rounded-xl border border-line px-4 py-2.5 text-sm">
                @if($club)
                    Gilt für <span class="font-medium">{{ $club->name }}</span>.
                @else
                    Gilt für alle Vereine ohne eigenen Belegkopf.
                    @if($ownHeaders->isNotEmpty())
                        Einen eigenen haben: {{ $ownHeaders->pluck('name')->join(', ', ' und ') }}.
                    @endif
                    Eigene Belegköpfe stehen unter <a href="{{ route('admin.clubs') }}" class="text-accent hover:underline">Vereine</a>.
                @endif
            </p>
        @endif

        <div class="grid gap-5 lg:grid-cols-[1fr_auto]">
            <div class="space-y-4">
                <x-setup.field label="Überschrift" name="title" hint="Wird groß gedruckt, pro Zeile passen ca. 16 Zeichen.">
                    <input id="setup-title" type="text" wire:model.live.debounce.300ms="title" maxlength="{{ $club ? 255 : 32 }}" placeholder="z. B. FF Musterdorf" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                </x-setup.field>
                <x-setup.field label="Vortext" name="intro" hint="Zum Beispiel Veranstaltung, Adresse oder UID. Zeilenumbrüche werden übernommen.">
                    <textarea id="setup-intro" wire:model.live.debounce.300ms="intro" rows="4" maxlength="{{ $club ? 1000 : 300 }}" placeholder="z. B. Zeltfest&#10;Hauptstraße 1, 1234 Musterdorf" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none"></textarea>
                </x-setup.field>
            </div>

            <div>
                <p class="mb-1 text-xs font-medium text-dim">Vorschau</p>
                <div class="w-[17rem] max-w-full rounded-lg border border-line bg-white px-4 py-4 font-mono text-[11px] leading-snug text-neutral-900 shadow-inner">
                    <p class="break-words text-center text-[18px] font-bold leading-tight">{{ trim($title) !== '' ? trim($title) : 'Zahlungsbeleg' }}</p>
                    @if(trim($intro) !== '')
                        <p class="mt-1 whitespace-pre-line break-words text-center">{{ trim($intro) }}</p>
                    @endif
                    @if(trim($title) !== '')
                        <p class="mt-2 text-center">Zahlungsbeleg</p>
                    @endif
                    <p class="mt-2 overflow-hidden whitespace-nowrap">================================</p>
                    <p>2x Bier</p>
                    <p>&nbsp;&nbsp;Summe: 9,00 EUR</p>
                    <p class="overflow-hidden whitespace-nowrap">================================</p>
                    <p>GESAMT: 9,00 EUR</p>
                </div>
            </div>
        </div>

        @if($isAdmin)
            <livewire:admin.settings.start-logo-form wire:key="setup-logo" />
        @endif
    </x-setup.step>
</div>
