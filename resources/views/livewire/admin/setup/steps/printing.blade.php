<div class="flex min-h-0 flex-1 flex-col">
    <x-setup.step title="Druck" text="Welcher Drucker die Zahlungsbelege ausgibt und wann. Die Bons für Schank und Küche ordnest du im Schritt Speisekarte zu.">

        @if($printers->isEmpty())
            <p class="rounded-xl border border-line px-4 py-2.5 text-sm text-dim">Es ist noch kein Drucker angelegt. Ohne Drucker kannst du hier einfach weitergehen.</p>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-setup.field label="Drucker für Zahlungsbelege" name="receiptPrinterId">
                <select id="setup-receiptPrinterId" wire:model.live="receiptPrinterId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    <option value="">— kein Drucker —</option>
                    @foreach($printers as $printer)
                        <option value="{{ $printer->id }}">{{ $printer->name }}{{ $printer->is_active ? '' : ' (inaktiv)' }}</option>
                    @endforeach
                </select>
            </x-setup.field>
            <x-setup.field label="Bon-Drucker der stationären Kassen" name="stationaryPrinterId">
                <select id="setup-stationaryPrinterId" wire:model="stationaryPrinterId" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    <option value="">— kein Drucker —</option>
                    @foreach($printers as $printer)
                        <option value="{{ $printer->id }}">{{ $printer->name }}{{ $printer->is_active ? '' : ' (inaktiv)' }}</option>
                    @endforeach
                </select>
            </x-setup.field>
        </div>

        <div class="grid gap-2 lg:grid-cols-2">
            <x-setup.toggle model="automatic" label="Automatischer Belegdruck" text="Nach jeder Zahlung kommt ein Beleg heraus. Für Vereine oft besser aus, das spart Papier." />
            <x-setup.toggle model="reprint" label="Manueller Belegdruck" text="Belege lassen sich auf Wunsch nachdrucken." />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-setup.field label="Schriftgröße Tisch" name="tableSize">
                <select id="setup-tableSize" wire:model="tableSize" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    @foreach($sizes as $size)<option value="{{ $size->value }}">{{ $size->label() }}</option>@endforeach
                </select>
            </x-setup.field>
            <x-setup.field label="Schriftgröße Produkte" name="productSize" hint="„Doppelt hoch“ ist gut lesbar und lässt lange Namen in einer Zeile.">
                <select id="setup-productSize" wire:model="productSize" class="rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm placeholder:text-dim/60 focus:border-accent focus:outline-none">
                    @foreach($sizes as $size)<option value="{{ $size->value }}">{{ $size->label() }}</option>@endforeach
                </select>
            </x-setup.field>
        </div>
    </x-setup.step>
</div>
