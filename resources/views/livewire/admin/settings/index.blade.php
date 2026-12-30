<div class="mx-auto max-w-3xl">

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">
            Einstellungen
        </h1>

        <p class="mt-1 text-sm text-dim">
            Globale Einstellungen für das Kassensystem.
        </p>
    </div>

    @if(session('settingsSaved'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free-soft px-4 py-3 text-sm text-free">
            {{ session('settingsSaved') }}
        </div>
    @endif

    {{-- Umschalten ohne Server: ungespeicherte Eingaben bleiben in allen Tabs erhalten --}}
    <div role="tablist" aria-label="Bereiche der Einstellungen" class="mb-5 flex flex-wrap gap-1 rounded-2xl border border-line bg-surface p-1.5">
        @foreach($tabs as $key => $label)
            <button
                type="button"
                role="tab"
                wire:key="tab-{{ $key }}"
                x-on:click="$wire.tab = '{{ $key }}'"
                x-bind:aria-selected="$wire.tab === '{{ $key }}'"
                x-bind:class="$wire.tab === '{{ $key }}' ? 'bg-accent text-accent-ink' : 'text-dim hover:bg-surface-2 hover:text-fg'"
                class="rounded-xl px-4 py-2 text-sm font-medium transition"
            >{{ $label }}</button>
        @endforeach
    </div>

    {{-- novalidate: der Browser kann Fehler in einem ausgeblendeten Tab nicht anzeigen, geprüft wird am Server --}}
    <form
        wire:submit="save"
        novalidate
        class="space-y-5"
    >
        <section x-show="$wire.tab === 'allgemein'" x-cloak class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="font-display text-lg font-semibold">Funktionen</h2>
            <p class="mt-1 text-sm text-dim">
                Was ausgeschaltet ist, verschwindet aus dem Menü und wirkt nicht mehr. Daten bleiben erhalten,
                beim Einschalten ist alles wieder da.
            </p>

            <div class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
                <div>
                    <p class="font-medium">Kartenzahlung</p>
                    <p class="mt-1 text-sm text-dim">Buttons für Kartenzahlung beim Abrechnen und der Menüpunkt Kartenterminals. Barzahlung ist immer verfügbar.</p>
                    @if($cardPaymentEnabled)
                        <p class="mt-2 text-xs font-medium text-free">Eingeschaltet</p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">Ausgeschaltet</p>
                    @endif
                </div>
                <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" wire:model.live="cardPaymentEnabled" class="peer sr-only">
                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                </label>
            </div>

            <div class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
                <div>
                    <p class="font-medium">Self Ordering</p>
                    <p class="mt-1 text-sm text-dim">Gäste bestellen und bezahlen am Tisch über einen QR-Code. Einzelne Tische lassen sich unter Tische ausnehmen.</p>
                    @if($selfOrderingEnabled)
                        <p class="mt-2 text-xs font-medium text-free">Eingeschaltet</p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">Ausgeschaltet</p>
                    @endif
                </div>
                <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" wire:model.live="selfOrderingEnabled" class="peer sr-only">
                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                </label>
            </div>

            @foreach($featureToggles as $key => $toggle)
                <div wire:key="feature-{{ $key }}" class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
                    <div>
                        <p class="font-medium">{{ $toggle['label'] }}</p>
                        <p class="mt-1 text-sm text-dim">{{ $toggle['description'] }}</p>
                        @if($toggle['locked'])
                            <p class="mt-2 text-xs font-medium text-dim">Immer an: {{ $toggle['locked'] }}</p>
                        @elseif($features[$key] ?? false)
                            <p class="mt-2 text-xs font-medium text-free">Eingeschaltet</p>
                        @else
                            <p class="mt-2 text-xs font-medium text-occupied">Ausgeschaltet</p>
                        @endif
                    </div>
                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                        <input type="checkbox" wire:model.live="features.{{ $key }}" class="peer sr-only" @disabled($toggle['locked'])>
                        <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40 peer-disabled:opacity-60"></span>
                        <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                    </label>
                </div>
            @endforeach
        </section>

        <section x-show="$wire.tab === 'bons'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">

                <h2 class="font-display text-lg font-semibold">
                    Drucker
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Welche Drucker Zahlungsbelege und die Bons der
                    stationären Kassen ausgeben. Drucker selbst werden unter
                    <a href="{{ route('admin.printers') }}" class="text-accent hover:underline">Drucker</a>
                    angelegt.
                </p>

            </div>

            <div class="grid gap-4 sm:grid-cols-2">

                <div>
                    <label for="receiptPrinterId" class="mb-2 block text-sm font-medium">
                        Drucker für Zahlungsbelege
                    </label>

                    <select
                        id="receiptPrinterId"
                        wire:model="receiptPrinterId"
                        class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                    >
                        <option value="">— kein Drucker —</option>
                        @foreach($printers as $printer)
                            <option value="{{ $printer->id }}">
                                {{ $printer->name }}{{ $printer->is_active ? '' : ' (inaktiv)' }}
                            </option>
                        @endforeach
                    </select>

                    @error('receiptPrinterId')
                        <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="stationaryPrinterId" class="mb-2 block text-sm font-medium">
                        Standard-Bon-Drucker der stationären Kassen
                    </label>

                    <select
                        id="stationaryPrinterId"
                        wire:model="stationaryPrinterId"
                        class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                    >
                        <option value="">— kein Drucker —</option>
                        @foreach($printers as $printer)
                            <option value="{{ $printer->id }}">
                                {{ $printer->name }}{{ $printer->is_active ? '' : ' (inaktiv)' }}
                            </option>
                        @endforeach
                    </select>

                    <p class="mt-1 text-xs text-dim">
                        Bestellungen an stationären Kassen werden hier statt an den
                        Stationen gedruckt. Jede Kassa kann unter
                        <a href="{{ route('admin.tables') }}" class="text-accent hover:underline">Tische</a>
                        einen eigenen Drucker bekommen – dort kommen dann auch
                        ihre Zahlungsbelege heraus.
                    </p>

                    @error('stationaryPrinterId')
                        <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                    @enderror
                </div>

            </div>

        </section>

        <section x-show="$wire.tab === 'bons'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">

                <h2 class="font-display text-lg font-semibold">
                    Schriftgröße am Bon
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Größe der Tischnummer und der Produkte auf Produktions-,
                    Storno- und Selbstbedienungsbons. Zahlungsbelege bleiben
                    unverändert.
                </p>

            </div>

            <div class="grid gap-5 md:grid-cols-[1fr_auto]">

                <div class="space-y-4">

                    <div>
                        <label for="printTableTextSize" class="mb-2 block text-sm font-medium">
                            Tisch
                        </label>

                        <select
                            id="printTableTextSize"
                            wire:model.live="printTableTextSize"
                            class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                        >
                            @foreach($textSizes as $size)
                                <option value="{{ $size->value }}">
                                    {{ $size->label() }} ({{ $size->charsPerLine() }} Zeichen/Zeile)
                                </option>
                            @endforeach
                        </select>

                        @error('printTableTextSize')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="printProductTextSize" class="mb-2 block text-sm font-medium">
                            Produkte
                        </label>

                        <select
                            id="printProductTextSize"
                            wire:model.live="printProductTextSize"
                            class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                        >
                            @foreach($textSizes as $size)
                                <option value="{{ $size->value }}">
                                    {{ $size->label() }} ({{ $size->charsPerLine() }} Zeichen/Zeile)
                                </option>
                            @endforeach
                        </select>

                        @error('printProductTextSize')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror
                    </div>

                    <p class="text-xs text-dim">
                        „Doppelt hoch“ ist gut lesbar und lässt lange Produktnamen
                        trotzdem in einer Zeile. Bei „Doppelt“ und „Dreifach groß“
                        werden längere Namen umgebrochen.
                    </p>

                </div>

                <div>
                    <p class="mb-2 text-sm font-medium">Vorschau</p>

                    <x-print-jobs.paper-slip :document="$productionPreview" />
                </div>

            </div>

        </section>

        <section x-show="$wire.tab === 'bons'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">

                <h2 class="font-display text-lg font-semibold">
                    Zahlungsbelege
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Legt fest, wann Zahlungsbelege automatisch oder
                    manuell gedruckt werden dürfen.
                </p>

            </div>

            <div class="space-y-4">

                {{-- Automatischer Druck --}}
                <div class="flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">

                    <div>

                        <p class="font-medium">
                            Automatischer Belegdruck
                        </p>

                        <p class="mt-1 text-sm text-dim">
                            Druckt direkt nach jeder Zahlung automatisch
                            einen Zahlungsbeleg.
                        </p>

                        @if($automaticReceiptPrintingEnabled)
                            <p class="mt-2 text-xs font-medium text-free">
                                Automatischer Druck aktiviert
                            </p>
                        @else
                            <p class="mt-2 text-xs font-medium text-occupied">
                                Automatischer Druck deaktiviert
                            </p>
                        @endif

                    </div>

                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">

                        <input
                            type="checkbox"
                            wire:model.live="automaticReceiptPrintingEnabled"
                            class="peer sr-only"
                        >

                        <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                        <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>

                    </label>

                </div>

                {{-- Manueller Druck --}}
                <div class="flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">

                    <div>

                        <p class="font-medium">
                            Manueller Belegdruck
                        </p>

                        <p class="mt-1 text-sm text-dim">
                            Erlaubt das spätere Drucken eines Belegs aus
                            der Bestell- oder Zahlungsdetailansicht.
                        </p>

                        @if($receiptReprintingEnabled)
                            <p class="mt-2 text-xs font-medium text-free">
                                Manueller Druck aktiviert
                            </p>
                        @else
                            <p class="mt-2 text-xs font-medium text-occupied">
                                Manueller Druck deaktiviert
                            </p>
                        @endif

                    </div>

                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">

                        <input
                            type="checkbox"
                            wire:model.live="receiptReprintingEnabled"
                            class="peer sr-only"
                        >

                        <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                        <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>

                    </label>

                </div>

            </div>

            <div class="mt-4 rounded-xl border border-line px-4 py-3">

                <p class="text-sm font-medium">
                    Empfohlene Einstellung für Vereine
                </p>

                <p class="mt-1 text-xs text-dim">
                    Automatischer Belegdruck aus, manueller Belegdruck ein.
                    Dadurch wird beim Kassieren kein Papier verbraucht,
                    ein Beleg kann an der Hauptkassa aber jederzeit auf
                    Wunsch gedruckt werden.
                </p>

            </div>

            <div class="mt-5 grid gap-5 md:grid-cols-[1fr_auto]">

                <div class="space-y-4">

                    <div>
                        <label for="receiptTitle" class="mb-2 block text-sm font-medium">
                            Überschrift auf dem Zahlungsbeleg
                        </label>

                        <input
                            id="receiptTitle"
                            type="text"
                            wire:model.live.debounce.300ms="receiptTitle"
                            maxlength="32"
                            placeholder="z. B. FF Musterdorf"
                            class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                        >

                        <p class="mt-1 text-xs text-dim">
                            Wird groß und fett gedruckt – pro Zeile passen ca. 16 Zeichen.
                            Leer lassen für „Zahlungsbeleg".
                        </p>

                        @error('receiptTitle')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="receiptIntro" class="mb-2 block text-sm font-medium">
                            Vortext
                        </label>

                        <textarea
                            id="receiptIntro"
                            wire:model.live.debounce.300ms="receiptIntro"
                            rows="3"
                            maxlength="300"
                            placeholder="z. B. Zeltfest 2026&#10;Hauptstraße 1, 1234 Musterdorf"
                            class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                        ></textarea>

                        <p class="mt-1 text-xs text-dim">
                            Erscheint zentriert unter der Überschrift, z. B. Veranstaltung,
                            Adresse oder UID. Zeilenumbrüche werden übernommen.
                        </p>

                        @error('receiptIntro')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

                {{-- Vorschau: 32 Zeichen breit wie der Bondrucker --}}
                <div>
                    <p class="mb-2 text-sm font-medium">Vorschau</p>

                    <div class="w-[19rem] max-w-full rounded-lg bg-white px-4 py-4 font-mono text-[12px] leading-snug text-neutral-900 shadow-inner">
                        <p class="break-words text-center text-[20px] font-bold leading-tight">
                            {{ trim($receiptTitle) !== '' ? trim($receiptTitle) : 'Zahlungsbeleg' }}
                        </p>

                        @if(trim($receiptIntro) !== '')
                            <p class="mt-1 whitespace-pre-line break-words text-center">{{ trim($receiptIntro) }}</p>
                        @endif

                        @if(trim($receiptTitle) !== '')
                            <p class="mt-2 text-center">Zahlungsbeleg</p>
                        @endif

                        <p class="mt-2 overflow-hidden whitespace-nowrap">================================</p>
                        <p>Beleg: #123</p>
                        <p>Tisch: 5</p>
                        <p class="overflow-hidden whitespace-nowrap">--------------------------------</p>
                        <p>2x Bier</p>
                        <p>&nbsp;&nbsp;Summe: 9,00 EUR</p>
                        <p class="overflow-hidden whitespace-nowrap">================================</p>
                        <p>GESAMT: 9,00 EUR</p>
                    </div>
                </div>

            </div>

        </section>

        <section x-show="$wire.tab === 'kassieren'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">

                <h2 class="font-display text-lg font-semibold">
                    Zahlungsarten
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Was Kellner beim Abrechnen anbieten können. Barzahlung ist
                    immer verfügbar, <strong>Kartenzahlung</strong> schaltest du
                    unter <strong>Allgemein</strong> ein und aus.
                </p>

            </div>

            <div class="flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">

                <div>

                    <p class="font-medium">
                        Bon / Gutschein
                    </p>

                    <p class="mt-1 text-sm text-dim">
                        Kellner können an der stationären Kassa gekaufte Bons
                        als Bezahlung annehmen. Eingelöste Bons zählen nicht
                        noch einmal zum Umsatz, der Bestand wird zurückgebucht.
                    </p>

                    @if($voucherPaymentEnabled)
                        <p class="mt-2 text-xs font-medium text-free">
                            Bon-Zahlung aktiviert
                        </p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">
                            Bon-Zahlung deaktiviert
                        </p>
                    @endif

                </div>

                <label class="relative inline-flex shrink-0 cursor-pointer items-center">

                    <input
                        type="checkbox"
                        wire:model.live="voucherPaymentEnabled"
                        class="peer sr-only"
                    >

                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>

                </label>

            </div>

            <div class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">

                <div>

                    <p class="font-medium">
                        Rabatte an der Kasse
                    </p>

                    <p class="mt-1 text-sm text-dim">
                        Kellner können beim Abrechnen einen Rabatt in Prozent
                        oder ein Freigetränk (100 %) geben – immer mit
                        Begründung. Rabatte stehen im Tagesabschluss.
                    </p>

                    @if($discountsEnabled)
                        <p class="mt-2 text-xs font-medium text-free">
                            Rabatte erlaubt
                        </p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">
                            Rabatte deaktiviert
                        </p>
                    @endif

                </div>

                <label class="relative inline-flex shrink-0 cursor-pointer items-center">

                    <input
                        type="checkbox"
                        wire:model.live="discountsEnabled"
                        class="peer sr-only"
                    >

                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>

                </label>

            </div>

            <div class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
                <div>
                    <p class="font-medium">Trinkgeld in der Kasse</p>
                    <p class="mt-1 text-sm text-dim">Beim Abrechnen kann der Kellner vor der Kartenzahlung Trinkgeld eingeben (aufrunden oder Betrag). Trinkgeld zählt nicht zum Umsatz und wird je Kellner ausgewiesen.</p>
                    @if($tipsEnabled)
                        <p class="mt-2 text-xs font-medium text-free">Trinkgeld-Eingabe aktiv</p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">Trinkgeld-Eingabe aus</p>
                    @endif
                </div>
                <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" wire:model.live="tipsEnabled" class="peer sr-only">
                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                </label>
            </div>

            <div class="mt-4 flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
                <div>
                    <p class="font-medium">Trinkgeld am Terminal abfragen</p>
                    <p class="mt-1 text-sm text-dim">Das SumUp-Terminal bietet dem Gast drei Prozentsätze an, wenn in der Kasse kein Trinkgeld eingegeben wurde. Gilt nicht für Tap to Pay; Solo ab Software 3.3.38.</p>
                    @if($terminalTipsEnabled)
                        <p class="mt-2 text-xs font-medium text-free">Auswahl am Terminal aktiv</p>
                    @else
                        <p class="mt-2 text-xs font-medium text-occupied">Auswahl am Terminal aus</p>
                    @endif
                </div>
                <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" wire:model.live="terminalTipsEnabled" class="peer sr-only">
                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                </label>
            </div>

            @if($terminalTipsEnabled)
                <div class="mt-3 rounded-xl bg-surface-2 p-4">
                    <label for="terminal-tip-rates" class="font-medium">Prozentsätze am Terminal</label>
                    <p class="mt-1 text-sm text-dim">Genau drei Werte, durch Komma getrennt.</p>
                    <input id="terminal-tip-rates" type="text" wire:model="terminalTipRates" placeholder="5, 10, 15"
                        class="mt-2 w-full max-w-xs rounded-xl border border-line bg-surface px-3 py-2 text-sm text-fg focus:border-accent focus:outline-none">
                    @error('terminalTipRates')
                        <p class="mt-1 text-sm text-occupied">{{ $message }}</p>
                    @enderror
                </div>
            @endif

        </section>

        <section x-show="$wire.tab === 'bestellen'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">

                <h2 class="font-display text-lg font-semibold">
                    Self Ordering
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Ermöglicht Gästen die Bestellung und Bezahlung
                    direkt am Tisch über einen QR-Code.
                </p>

            </div>

            @unless($selfOrderingEnabled)
                <p class="rounded-xl bg-surface-2 p-4 text-sm text-dim">
                    Self Ordering ist ausgeschaltet. Einschalten kannst du es unter <strong>Allgemein</strong>.
                </p>
            @endunless

            <div class="mt-5">
                <label
                    for="selfOrderingTitle"
                    class="mb-2 block text-sm font-medium"
                >
                    Überschrift auf der QR-Tischkarte
                </label>

                <input
                    id="selfOrderingTitle"
                    type="text"

                    wire:model.defer="selfOrderingTitle"

                    maxlength="80"

                    class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                >

                <p class="mt-1 text-xs text-dim">
                    Wird auf den QR-Tischkarten für Gäste angezeigt.
                </p>

                @error('selfOrderingTitle')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>

            <div class="mt-4">

                <label
                    for="selfOrderingSubtitle"
                    class="mb-2 block text-sm font-medium"
                >
                    Untertitel auf der QR-Tischkarte
                </label>

                <input
                    id="selfOrderingSubtitle"
                    type="text"

                    wire:model.defer="selfOrderingSubtitle"

                    maxlength="120"

                    class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                >

                @error('selfOrderingSubtitle')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror

            </div>

            @if($clubs->isNotEmpty())
                <div class="mt-4">
                    <label for="selfOrderClubId" class="mb-2 block text-sm font-medium">
                        Kassierender Verein (Online-Zahlung)
                    </label>

                    <select
                        id="selfOrderClubId"
                        wire:model.defer="selfOrderClubId"
                        class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                    >
                        @foreach($clubs as $club)
                            <option value="{{ $club->is_default ? '' : $club->id }}">{{ $club->name }}</option>
                        @endforeach
                    </select>

                    <p class="mt-1 text-xs text-dim">
                        Über dessen SumUp-Konto zahlen die Gäste. Einzelne Tische können unter Tische abweichen.
                    </p>
                </div>
            @endif

        </section>

        @if($features['cash_counts'] ?? false)
            <section x-show="$wire.tab === 'kassieren'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

                <div class="mb-5">
                    <h2 class="font-display text-lg font-semibold">
                        Abschöpfen
                    </h2>

                    <p class="mt-1 text-sm text-dim">
                        Hat ein Kellner laut System zu viel Bargeld in der Geldtasche, erinnert ihn
                        ein Popup an der Kasse. Gebucht wird die Abgabe unter Kassensturz.
                    </p>
                </div>

                <div class="rounded-xl bg-surface-2 p-4">
                    <label for="cashSkimLimit" class="font-medium">
                        Hinweis ab Bargeld in der Geldtasche (€)
                    </label>

                    <input
                        id="cashSkimLimit"
                        type="number"
                        min="0"
                        max="100000"
                        step="1"
                        placeholder="z. B. 1000"
                        wire:model="cashSkimLimit"
                        class="mt-2 w-32 rounded-xl border border-line bg-surface px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                    >

                    <p class="mt-1 text-xs text-dim">
                        Wechselgeld zählt mit. Leer oder 0 = kein Hinweis.
                    </p>

                    @error('cashSkimLimit')
                        <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                    @enderror
                </div>

            </section>
        @endif

        <section x-show="$wire.tab === 'bestellen'" x-cloak class="rounded-2xl border border-line bg-surface p-5">

            <div class="mb-5">
                <h2 class="font-display text-lg font-semibold">
                    Abholnummern
                </h2>

                <p class="mt-1 text-sm text-dim">
                    Eingeschaltet wird die Abholnummer je Tisch oder Kasse unter Tische.
                    Angezeigt wird sie auf der Abholanzeige und an der Ausgabe.
                </p>
            </div>

            <div class="rounded-xl bg-surface-2 p-4">
                <label for="pickupReadyMinutes" class="font-medium">
                    Abholbereite Nummern ausblenden nach (Minuten)
                </label>

                <input
                    id="pickupReadyMinutes"
                    type="number"
                    min="0"
                    max="240"
                    wire:model="pickupReadyMinutes"
                    class="mt-2 w-32 rounded-xl border border-line bg-surface px-3 py-2.5 text-fg outline-none transition focus:border-accent"
                >

                <p class="mt-1 text-xs text-dim">
                    Nicht abgeholte Nummern verschwinden danach von selbst. 0 = nur durch Antippen an der Ausgabe.
                </p>

                @error('pickupReadyMinutes')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>

        </section>

        {{-- speichert alle Tabs gemeinsam; E-Mail hat einen eigenen Knopf --}}
        <div x-show="$wire.tab !== 'email'" x-cloak class="flex justify-end">

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="rounded-xl bg-accent px-5 py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98] disabled:opacity-50"
            >
                <span
                    wire:loading.remove
                    wire:target="save"
                >
                    Einstellungen speichern
                </span>

                <span
                    wire:loading
                    wire:target="save"
                >
                    Wird gespeichert …
                </span>
            </button>

        </div>

    </form>

    {{-- Eigene Komponente mit eigenem Speichern (Passwort verschlüsselt) --}}
    <div x-show="$wire.tab === 'email'" x-cloak>
        <livewire:admin.settings.mail-settings-form />
    </div>

    {{-- Vereinslogo der Startseite (sofort gespeichert) --}}
    <div x-show="$wire.tab === 'allgemein'" x-cloak class="mt-5">
        <livewire:admin.settings.start-logo-form />
    </div>

    <div x-show="$wire.tab === 'allgemein'" x-cloak class="mt-6 flex items-center justify-between gap-3 rounded-2xl border border-occupied/30 bg-surface p-4">
        <p class="text-sm text-dim">
            Veranstaltung beendet oder das Gerät wird weitergegeben?
        </p>
        <a
            href="{{ route('admin.system-reset') }}"
            class="shrink-0 rounded-full border border-occupied/40 px-3 py-1.5 text-xs font-medium text-occupied transition hover:bg-occupied/10"
        >
            Zur Datenbereinigung →
        </a>
    </div>

</div>
