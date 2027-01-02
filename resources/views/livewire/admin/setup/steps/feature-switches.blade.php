<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Funktionen & Zahlung" text="Was ausgeschaltet ist, verschwindet aus Kasse und Menü. Alles lässt sich später in den Einstellungen ändern.">
        <div>
            <p class="mb-2 text-sm font-medium">An der Kasse</p>
            <div class="grid gap-2 lg:grid-cols-2">
                @foreach($switches as $key => [$label, $text])
                    <x-setup.toggle wire:key="switch-{{ $key }}" :model="'values.'.$key" :label="$label" :text="$text" />
                @endforeach
            </div>
        </div>
        <div>
            <p class="mb-2 text-sm font-medium">Weitere Funktionen</p>
            <div class="grid gap-2 lg:grid-cols-2">
                @foreach($toggles as $key => $toggle)
                    <x-setup.toggle wire:key="toggle-{{ $key }}" :model="'features.'.$key" :label="$toggle['label']" :text="$toggle['description']" :locked="$toggle['locked']" />
                @endforeach
            </div>
        </div>
    </x-setup.step>
</div>
