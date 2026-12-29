<div class="mx-auto max-w-3xl px-4 pb-10 pt-4 sm:px-6">

    {{-- Kurzes Popup nach erfolgreicher Kartenzahlung --}}
    <div
        x-data="{ amount: null, tip: null, timer: null }"
        x-on:card-payment-succeeded.window="
            amount = $event.detail.amount;
            tip = $event.detail.tip;
            navigator.vibrate?.(150);
            clearTimeout(timer);
            timer = setTimeout(() => amount = null, 2500);
        "
        x-show="amount !== null"
        style="display: none"
        x-on:click="amount = null"
        role="status"
        class="fixed inset-0 z-[9980] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
    >
        <div class="w-full max-w-sm rounded-2xl border border-free/40 bg-surface p-6 text-center text-fg shadow-xl">
            <span class="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-free-soft text-free">
                <flux:icon.check class="size-6" />
            </span>
            <p class="font-display text-lg font-semibold">Kartenzahlung erfolgreich</p>
            <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-free"><span x-text="amount"></span> €</p>
            <p x-show="tip" class="mt-1 text-sm text-dim">inkl. <span x-text="tip"></span> € Trinkgeld</p>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    @if($paymentFinished)

        <div class="flex flex-col items-center gap-3 rounded-3xl border border-free/40 bg-free-soft px-6 py-12 text-center">

            <span class="text-5xl">✅</span>

            <h1 class="font-display text-2xl font-semibold">Zahlung erfolgreich</h1>

            <p class="text-dim">Tisch {{ $table->number }}</p>

            @if($lastPayment)
                <div class="mt-2">
                    <p class="text-sm text-dim">
                        Zahlungsart: {{ \App\Models\Payment::methodLabel($lastPayment->payment_method) }}
                    </p>
                    <p class="font-display text-3xl font-semibold tabular-nums text-free">
                        {{ number_format($lastPayment->amount, 2, ',', '.') }} €
                    </p>
                    @if((float) $lastPayment->tip_amount > 0)
                        <p class="text-sm text-dim">+ {{ number_format($lastPayment->tip_amount, 2, ',', '.') }} € Trinkgeld</p>
                    @endif
                </div>
            @endif

            @error('receiptPrint')
            <p class="text-sm text-occupied">{{ $message }}</p>
            @enderror

            <div class="mt-6 flex w-full max-w-xs flex-col gap-2">
                @if($lastPayment)
                    <button
                        type="button"
                        wire:click="printReceipt({{ $lastPayment->id }})"
                        wire:loading.attr="disabled"
                        wire:target="printReceipt({{ $lastPayment->id }})"
                        class="w-full rounded-xl border border-line py-3 text-sm font-medium text-dim transition hover:border-accent hover:text-accent disabled:opacity-60"
                    >
                        Zahlungsbeleg drucken
                    </button>
                @endif

                <button
                    wire:click="backToPos"
                    class="w-full rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98]"
                >
                    Zurück zur Kasse
                </button>
            </div>

        </div>

    @else

        <div class="mb-4 flex items-center gap-3">
            <a
                href="{{ $this->backUrl }}"
                class="flex h-9 w-9 items-center justify-center rounded-full border border-line text-dim transition hover:border-accent hover:text-accent"
                aria-label="Zurück zur Kasse"
            >
                ←
            </a>
            <h1 class="font-display text-xl font-semibold tracking-tight">
                Abrechnung · Tisch {{ $table->number }}
            </h1>
        </div>

        @if(! $order)

            <div class="rounded-2xl border border-line bg-surface px-5 py-8 text-center">
                <p class="text-dim">Keine offene Bestellung vorhanden.</p>
                <a href="{{ $this->backUrl }}" class="mt-3 inline-block text-sm font-medium text-accent">
                    Zurück zur Kasse
                </a>
            </div>

        @else

            {{-- Hinweise zur Zahlung als Popup, damit sie niemand übersieht --}}
            @if($paymentErrorMessage)
                <div
                    role="alertdialog"
                    aria-modal="true"
                    aria-labelledby="payment-error-title"
                    class="fixed inset-0 z-[9980] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
                    x-init="navigator.vibrate?.([200, 100, 200])"
                >
                    @if($cardPaymentCanceled)
                        <div class="w-full max-w-sm rounded-2xl border border-occupied/50 bg-surface p-6 text-center text-fg shadow-xl">
                            <span class="mx-auto mb-4 flex size-20 items-center justify-center rounded-full bg-occupied text-white">
                                <flux:icon.x-mark class="size-12" />
                            </span>
                            <p id="payment-error-title" class="font-display text-2xl font-semibold text-occupied">Zahlung abgebrochen</p>

                            <p class="mt-3 break-words text-base">{{ $paymentErrorMessage }}</p>
                    @else
                        <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-fg shadow-xl">
                            <div class="flex items-center gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-occupied-soft text-occupied">
                                    <flux:icon.exclamation-triangle class="size-5" />
                                </span>
                                <p id="payment-error-title" class="font-display text-lg font-semibold">Zahlung nicht abgeschlossen</p>
                            </div>

                            <p class="mt-4 break-words text-base">{{ $paymentErrorMessage }}</p>
                    @endif

                        <button
                            type="button"
                            wire:click="dismissPaymentError"
                            class="mt-6 w-full rounded-xl bg-accent px-4 py-3 text-sm font-semibold text-accent-ink transition hover:opacity-90"
                        >
                            OK
                        </button>
                    </div>
                </div>
            @endif

            @if($pendingCardPayment = $this->pendingCardPayment)
                {{-- Ergebnis vom SumUp-Terminal abholen, bis die Zahlung abgeschlossen ist --}}
                <div
                    wire:poll.2s="pollCardPayment"
                    role="alertdialog"
                    aria-modal="true"
                    aria-labelledby="card-payment-title"
                    class="fixed inset-0 z-[9980] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
                >
                    <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-center text-fg shadow-xl">
                        <div class="mx-auto mb-5 h-10 w-10 animate-spin rounded-full border-4 border-line border-t-accent"></div>

                        <p id="card-payment-title" class="font-display text-lg font-semibold">
                            Kartenzahlung läuft
                        </p>
                        <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-accent">
                            {{ number_format((float) $pendingCardPayment->amount + (float) $pendingCardPayment->tip_amount, 2, ',', '.') }} €
                        </p>
                        @if((float) $pendingCardPayment->tip_amount > 0)
                            <p class="text-sm text-dim">inkl. {{ number_format((float) $pendingCardPayment->tip_amount, 2, ',', '.') }} € Trinkgeld</p>
                        @elseif($pendingCardPayment->terminal_tip)
                            <p class="text-sm text-dim">Der Gast kann am Terminal Trinkgeld wählen.</p>
                        @endif
                        <p class="mt-3 text-sm text-dim">
                            @if($pendingCardPayment->isTapToPay())
                                Tap to Pay: Karte oder Handy des Gastes an dieses Gerät halten.
                            @else
                                Bitte am Terminal „{{ $pendingCardPayment->cardReader?->name ?? 'SumUp' }}“ bezahlen.
                            @endif
                        </p>

                        <button
                            wire:click="cancelCardPayment"
                            wire:loading.attr="disabled"
                            class="mt-6 w-full rounded-xl border border-occupied/40 px-4 py-3 text-sm font-semibold text-occupied transition hover:bg-occupied/10 disabled:opacity-60"
                        >
                            Abbrechen
                        </button>
                    </div>
                </div>
            @endif

            {{-- Summen-Kacheln --}}
            <div class="mb-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div class="rounded-xl border border-line bg-surface p-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-dim">Gesamt</p>
                    <p class="font-display text-lg font-semibold tabular-nums">{{ number_format($this->totalAmount, 2, ',', '.') }} €</p>
                </div>
                <div class="rounded-xl border border-line bg-surface p-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-dim">Bezahlt</p>
                    <p class="font-display text-lg font-semibold tabular-nums text-free">{{ number_format($this->paidAmount, 2, ',', '.') }} €</p>
                </div>
                <div class="rounded-xl border border-line bg-surface p-3">
                    @if($this->openAmount < 0)
                        <p class="text-xs font-medium uppercase tracking-wide text-dim">Auszahlung</p>
                        <p class="font-display text-lg font-semibold tabular-nums text-occupied">{{ number_format(abs($this->openAmount), 2, ',', '.') }} €</p>
                    @else
                        <p class="text-xs font-medium uppercase tracking-wide text-dim">Offen</p>
                        <p class="font-display text-lg font-semibold tabular-nums text-occupied">{{ number_format($this->openAmount, 2, ',', '.') }} €</p>
                    @endif
                </div>
                <div class="rounded-xl border border-accent/50 bg-accent/10 p-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-accent">Auswahl</p>
                    <p class="font-display text-lg font-semibold tabular-nums text-accent">{{ number_format($this->selectedTotal, 2, ',', '.') }} €</p>
                </div>
            </div>

            {{-- Offene Positionen --}}
            <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-dim">Offene Positionen · antippen zum Auswählen</h2>

            <div class="mb-5 flex flex-col gap-2">
                @foreach($this->openItems as $item)

                    @php
                        $selectedQuantity = (int) (
                            $selectedForPayment[$item->id] ?? 0
                        );

                        $openQuantity = max(
                            0,
                            $item->open_quantity - $selectedQuantity
                        );
                    @endphp

                    @if($openQuantity > 0)
                        <button
                            wire:click="addToPayment({{ $item->id }})"
                            class="flex items-center justify-between rounded-xl border border-line bg-surface px-4 py-3 text-left transition active:scale-[0.99] active:border-accent"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium">{{ $openQuantity }}× {{ $item->product->name }}@if($item->is_deposit_return) <span class="text-dim">(Rückgabe)</span>@endif</p>
                                @if($item->note)
                                    <p class="text-xs text-dim">Notiz: {{ $item->note }}</p>
                                @endif
                                @if($item->discount_percent)
                                    <p class="text-xs text-accent">−{{ $item->discount_percent }} % · {{ $item->discount_reason }}</p>
                                @endif
                            </div>
                            <p class="shrink-0 pl-3 font-display font-semibold tabular-nums">
                                {{ number_format($item->price * $openQuantity, 2, ',', '.') }} €
                            </p>
                        </button>
                    @endif

                @endforeach
            </div>

            {{-- Zur Zahlung ausgewählt --}}
            @if(count($selectedForPayment) > 0)

                <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-dim">Zu bezahlen · antippen zum Entfernen</h2>

                <div class="mb-5 flex flex-col gap-2">
                    @foreach($selectedForPayment as $itemId => $quantity)

                        @php
                            $item = $order->items->firstWhere(
                                'id',
                                (int) $itemId
                            );

                            $quantity = $item
                                ? min((int) $quantity, $item->open_quantity)
                                : 0;
                        @endphp

                        @if($item && $quantity > 0)
                            <button
                                wire:click="removeFromPayment({{ $item->id }})"
                                class="flex items-center justify-between rounded-xl border border-accent/50 bg-accent/10 px-4 py-3 text-left transition active:scale-[0.99]"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $quantity }}× {{ $item->product->name }}@if($item->is_deposit_return) <span class="text-dim">(Rückgabe)</span>@endif</p>
                                    @if($item->note)
                                        <p class="text-xs text-dim">Notiz: {{ $item->note }}</p>
                                    @endif
                                </div>
                                <p class="shrink-0 pl-3 font-display font-semibold tabular-nums text-accent">
                                    {{ number_format($item->price * $quantity, 2, ',', '.') }} €
                                </p>
                            </button>
                        @endif

                    @endforeach
                </div>

            @endif

            {{-- Zahlungen-Verlauf --}}
            <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-dim">Zahlungen</h2>

            @error('receiptPrint')
            <div class="mb-3 rounded-lg bg-occupied-soft px-3 py-2 text-sm text-occupied">
                {{ $message }}
            </div>
            @enderror

            @if($order->payments->isEmpty())

                <p class="mb-5 text-sm text-dim">Noch keine Zahlungen.</p>

            @else

                <div class="mb-5 flex flex-col gap-1.5">
                    @foreach($order->payments as $payment)
                        <div class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-sm">
                            <span class="text-dim">{{ $payment->created_at->format('H:i') }} · {{ \App\Models\Payment::methodLabel($payment->payment_method) }}@if($payment->helper) ({{ $payment->helper->name }})@endif</span>

                            <div class="flex items-center gap-3">
                                <span class="font-medium tabular-nums">{{ number_format($payment->amount, 2, ',', '.') }} €@if((float) $payment->tip_amount > 0)<span class="ml-1 text-xs font-normal text-dim">+ {{ number_format($payment->tip_amount, 2, ',', '.') }} Trinkgeld</span>@endif</span>

                                <button
                                    type="button"
                                    wire:click="printReceipt({{ $payment->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="printReceipt({{ $payment->id }})"
                                    class="rounded-full border border-line px-2.5 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent disabled:opacity-60"
                                >
                                    🖨 Beleg
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

            @endif

            {{-- Rechnungsempfänger --}}
            <details class="mb-5 rounded-xl border border-line bg-surface px-4 py-3">
                <summary class="cursor-pointer text-xs font-semibold uppercase tracking-wide text-dim">
                    Rechnungsempfänger (optional)
                </summary>

                <div class="mt-3 flex flex-col gap-2.5">

                    <input
                        type="text"
                        wire:model="invoiceRecipientName"
                        placeholder="Name / Firma"
                        class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                    >

                    <textarea
                        wire:model="invoiceRecipientAddress"
                        placeholder="Adresse (Straße, PLZ, Ort)"
                        rows="2"
                        class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                    ></textarea>

                    <input
                        type="text"
                        wire:model="invoiceRecipientVatId"
                        placeholder="UID-Nummer"
                        class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                    >

                </div>
            </details>

            {{-- Zahlungs-Aktionen --}}
            @php
                $cardPaymentEnabled = $this->cardPaymentEnabled;
                /*
                 * Tap to Pay (Apple-Vorgaben, gilt auch für Android): ganz oben und
                 * nie ausgeblendet. Geht es gerade nicht, nennt der Knopf
                 * den Grund; ist es noch nicht aktiviert, startet er die
                 * Aktivierung.
                 */
                $tapToPayButton = $tapToPaySupported && $this->tapToPayConfigured;
                $tapToPayReady = $tapToPayButton && $tapToPayAvailable && $tapToPayActivated;
                // Terminal-Knöpfe auch ohne Terminal zeigen, solange es keine
                // Alternative gibt: der Hinweis erklärt dann, was fehlt.
                $reader = $cardPaymentEnabled && ($this->cardReaderAvailable || ! $tapToPayButton);
            @endphp

            @if($tapToPayButton)
                <div class="mb-2.5 grid grid-cols-2 gap-2.5" aria-label="Tap to Pay">
                    @foreach(['selected' => 'Auswahl', 'remaining' => 'Rest'] as $tapMode => $tapLabel)
                        <button
                            type="button"
                            @if($tapToPayReady)
                                wire:click="{{ $tapMode === 'selected' ? 'startSelectedCardPayment' : 'startRemainingCardPayment' }}('tap_to_pay')"
                            @elseif($tapToPayAvailable)
                                x-on:click="window.__wolfcashTapToPayActivate?.()"
                            @else
                                wire:click="tapToPayUnavailable"
                            @endif
                            class="flex items-center justify-center gap-2 rounded-xl bg-fg py-3.5 text-sm font-semibold text-surface transition active:scale-[0.98]"
                        >
                            {{-- wave.3.right.circle (SF Symbol, Apple-Vorgabe) --}}
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" class="size-5 shrink-0" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <circle cx="7.5" cy="12" r="1.1" fill="currentColor" stroke="none" />
                                <path d="M9.62 9.88a3 3 0 0 1 0 4.24" />
                                <path d="M11.39 8.11a5.5 5.5 0 0 1 0 7.78" />
                                <path d="M13.16 6.34a8 8 0 0 1 0 11.32" />
                            </svg>
                            <span>{{ $tapLabel }} · Tap to Pay</span>
                        </button>
                    @endforeach
                </div>

                {{-- Nur iPhone: unter Android gibt es keine Aktivierung. --}}
                @unless($tapToPayActivated || ! $tapToPayAvailable)
                    <p class="-mt-1 mb-2.5 text-xs text-dim">Tap to Pay auf dem iPhone ist noch nicht aktiviert: Knopf antippen, ein Admin bestätigt einmalig.</p>
                @endunless
            @endif

            <div class="grid grid-cols-2 gap-2.5">
                <button
                    wire:click="paySelected('cash')"
                    class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98]"
                >
                    Auswahl · Bar
                </button>
                @if($reader)
                    <button
                        wire:click="startSelectedCardPayment"
                        class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98]"
                    >
                        Auswahl · Karte
                    </button>
                @endif
                <button
                    wire:click="payOpen('cash')"
                    class="rounded-xl border border-line py-3 text-sm font-medium text-fg transition active:scale-[0.98]"
                >
                    Rest · Bar
                </button>
                @if($reader)
                    <button
                        wire:click="startRemainingCardPayment"
                        class="rounded-xl border border-line py-3 text-sm font-medium text-fg transition active:scale-[0.98]"
                    >
                        Rest · Karte
                    </button>
                @endif

            </div>

            @if($this->tipsEnabled && ($reader || $tapToPayButton))
                <button
                    type="button"
                    wire:click="openTip"
                    @class([
                        'mt-2.5 flex w-full items-center justify-between rounded-xl border px-4 py-2.5 text-sm transition active:scale-[0.98]',
                        'border-free/50 bg-free/10 text-free' => $tip > 0,
                        'border-line text-fg' => $tip <= 0,
                    ])
                >
                    <span class="font-medium">Trinkgeld</span>
                    <span class="tabular-nums">
                        {{ $tip > 0 ? '+ '.number_format($tip, 2, ',', '.').' € bei der nächsten Kartenzahlung' : 'keines' }}
                    </span>
                </button>
            @endif

            @if($this->tapToPayConfigured && ! $tapToPayAvailable && $tapToPayUnavailableReason)
                <div class="mt-2.5 flex items-start justify-between gap-3 rounded-xl border border-line px-3 py-2 text-xs text-dim">
                    <span>Tap to Pay nicht verfügbar: {{ $tapToPayUnavailableReason }}</span>
                    <button
                        type="button"
                        x-on:click="window.__wolfcashTapToPayRecheck?.()"
                        class="shrink-0 font-medium text-fg underline"
                    >
                        Erneut prüfen
                    </button>
                </div>
            @endif

            @if($this->voucherPaymentEnabled)
                <div class="mt-2.5 grid grid-cols-2 gap-2.5">
                    <button
                        wire:click="paySelected('voucher')"
                        wire:confirm="Auswahl mit Bon bezahlen? Bitte den Papierbon einbehalten."
                        class="rounded-xl border border-dashed border-accent/60 py-3 text-sm font-medium text-accent transition active:scale-[0.98]"
                    >
                        Auswahl · Bon
                    </button>
                    <button
                        wire:click="payOpen('voucher')"
                        wire:confirm="Gesamten Rest mit Bon bezahlen? Bitte den Papierbon einbehalten."
                        class="rounded-xl border border-dashed border-accent/60 py-3 text-sm font-medium text-accent transition active:scale-[0.98]"
                    >
                        Rest · Bon
                    </button>
                </div>
            @endif
            @if($this->helpersAvailable || $this->discountsEnabled)
                <div class="mt-2.5 grid grid-cols-2 gap-2.5">
                    @if($this->helpersAvailable)
                        <button
                            type="button"
                            wire:click="openHelper"
                            class="rounded-xl border border-line py-3 text-sm font-medium text-fg transition active:scale-[0.98]"
                        >
                            Helfer
                        </button>
                    @endif
                    @if($this->discountsEnabled)
                        <button
                            type="button"
                            wire:click="openDiscount"
                            class="rounded-xl border border-line py-3 text-sm font-medium text-fg transition active:scale-[0.98]"
                        >
                            Rabatt auf Auswahl
                        </button>
                    @endif
                </div>
            @endif

            {{-- Trinkgeld-Popup --}}
            @if($showTip)
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="tip-title"
                    class="fixed inset-0 z-[9970] flex items-end justify-center bg-black/70 sm:items-center sm:p-4"
                    wire:keydown.escape.window="closeTip"
                >
                    <div class="w-full max-w-md rounded-t-3xl border border-line bg-ink-soft p-5 shadow-2xl sm:rounded-3xl">
                        <p id="tip-title" class="font-display text-lg font-semibold">Trinkgeld</p>
                        <p class="mt-1 text-sm text-dim">
                            Wird bei der nächsten Kartenzahlung zusätzlich abgebucht
                            ({{ $this->selectedForPayment !== [] ? 'Auswahl' : 'Rest' }}: {{ number_format($this->tipBase, 2, ',', '.') }} €).
                        </p>

                        @if($this->tipRoundUpOptions !== [])
                            <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-dim">Aufrunden auf</p>
                            <div class="mt-2 grid grid-cols-3 gap-2">
                                @foreach($this->tipRoundUpOptions as $total)
                                    <button
                                        type="button"
                                        wire:click="setTipTotal({{ $total }})"
                                        class="rounded-xl border border-line py-2.5 text-sm font-semibold tabular-nums text-fg transition active:scale-[0.98]"
                                    >
                                        {{ number_format($total, 2, ',', '.') }} €
                                        <span class="block text-xs font-normal text-dim">+ {{ number_format($total - $this->tipBase, 2, ',', '.') }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <form wire:submit="applyTip" class="mt-4">
                            <label for="tip-input" class="text-xs font-semibold uppercase tracking-wide text-dim">Trinkgeld in €</label>
                            <input
                                id="tip-input"
                                type="text"
                                inputmode="decimal"
                                wire:model="tipInput"
                                placeholder="z. B. 2,50"
                                class="mt-2 w-full rounded-xl border border-line bg-surface px-4 py-3 text-base tabular-nums text-fg focus:border-accent focus:outline-none"
                            >
                            @error('tipInput')
                                <p class="mt-1 text-sm text-occupied">{{ $message }}</p>
                            @enderror

                            <div class="mt-4 grid grid-cols-3 gap-2">
                                <button type="button" wire:click="closeTip" class="rounded-xl border border-line py-3 text-sm font-medium text-fg">Abbrechen</button>
                                <button type="button" wire:click="clearTip" class="rounded-xl border border-line py-3 text-sm font-medium text-fg">Kein Trinkgeld</button>
                                <button type="submit" class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink">Übernehmen</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            {{-- Rabatt-Popup --}}
            @if($showDiscount)
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="discount-title"
                    class="fixed inset-0 z-[9970] flex items-end justify-center bg-black/70 sm:items-center sm:p-4"
                    wire:keydown.escape.window="closeDiscount"
                >
                    <div class="w-full max-w-md rounded-t-3xl border border-line bg-ink-soft p-5 shadow-2xl sm:rounded-3xl">
                        <p id="discount-title" class="font-display text-lg font-semibold">Rabatt auf Auswahl</p>
                        <p class="mt-1 text-sm text-dim">Auswahl: {{ number_format($this->selectedTotal, 2, ',', '.') }} €. 100 % = Freigetränk.</p>

                        <div class="mt-4 grid grid-cols-4 gap-2">
                            @foreach([10, 20, 50, 100] as $preset)
                                <button
                                    type="button"
                                    wire:click="$set('discountPercent', '{{ $preset }}')"
                                    @class([
                                        'rounded-xl border py-2.5 text-sm font-semibold transition',
                                        'border-accent bg-accent/10 text-accent' => (string) $discountPercent === (string) $preset,
                                        'border-line text-fg' => (string) $discountPercent !== (string) $preset,
                                    ])
                                >
                                    {{ $preset }} %
                                </button>
                            @endforeach
                        </div>

                        <label class="mt-3 block text-sm font-medium" for="discount-percent">Rabatt in %</label>
                        <input
                            id="discount-percent"
                            type="text"
                            inputmode="numeric"
                            wire:model.live.debounce.300ms="discountPercent"
                            class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                        >
                        @error('discountPercent')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror

                        <label class="mt-3 block text-sm font-medium" for="discount-reason">Begründung</label>
                        <input
                            id="discount-reason"
                            type="text"
                            wire:model="discountReason"
                            placeholder="z. B. Reklamation, Sponsor, Musiker"
                            class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                        >
                        @error('discountReason')
                            <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                        @enderror

                        <div class="mt-5 grid grid-cols-2 gap-2.5">
                            <button type="button" wire:click="closeDiscount" class="rounded-xl border border-line py-3 text-sm font-medium text-dim">
                                Abbrechen
                            </button>
                            <button type="button" wire:click="applyDiscount" wire:loading.attr="disabled" class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink disabled:opacity-60">
                                Rabatt geben
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Helfer-Popup --}}
            @if($showHelper)
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="helper-title"
                    class="fixed inset-0 z-[9970] flex items-end justify-center bg-black/70 sm:items-center sm:p-4"
                    wire:keydown.escape.window="closeHelper"
                >
                    <div class="max-h-[calc(100dvh-1rem)] w-full max-w-md overflow-y-auto rounded-t-3xl border border-line bg-ink-soft p-5 shadow-2xl sm:rounded-3xl">
                        <p id="helper-title" class="font-display text-lg font-semibold">Als Helfer buchen</p>

                        @if($helper = $this->selectedHelper)
                            <div class="mt-4 rounded-xl border border-accent/50 bg-accent/10 p-4">
                                <p class="font-display text-lg font-semibold">{{ $helper->name }}</p>
                                <p class="mt-1 text-sm text-dim">{{ $this->helperRemaining }}</p>
                                <button type="button" wire:click="clearHelper" class="mt-2 text-xs font-medium text-accent underline">
                                    Anderen Helfer wählen
                                </button>
                            </div>
                        @else
                            <label class="mt-4 block text-sm font-medium" for="helper-search">Code scannen oder Name suchen</label>
                            <input
                                id="helper-search"
                                type="text"
                                autocomplete="off"
                                autofocus
                                wire:model.live.debounce.250ms="helperSearch"
                                wire:keydown.enter.prevent="findHelper"
                                class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-base focus:border-accent focus:outline-none"
                            >

                            @if($this->helperMatches->isNotEmpty())
                                <div class="mt-2 flex flex-col gap-1.5">
                                    @foreach($this->helperMatches as $match)
                                        <button
                                            type="button"
                                            wire:key="helper-match-{{ $match->id }}"
                                            wire:click="selectHelper({{ $match->id }})"
                                            class="rounded-lg border border-line bg-surface px-3 py-2 text-left text-sm font-medium transition hover:border-accent"
                                        >
                                            {{ $match->name }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <x-qr-scan-button method="findHelper" class="mt-3" />
                        @endif

                        @error('helper')
                            <p class="mt-3 rounded-lg bg-occupied-soft px-3 py-2 text-sm text-occupied">{{ $message }}</p>
                        @enderror

                        <div class="mt-5 grid grid-cols-2 gap-2.5">
                            <button
                                type="button"
                                wire:click="payHelper('selected')"
                                @disabled(! $this->selectedHelper)
                                class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink disabled:opacity-50"
                            >
                                Auswahl · Helfer
                            </button>
                            <button
                                type="button"
                                wire:click="payHelper('remaining')"
                                @disabled(! $this->selectedHelper)
                                class="rounded-xl border border-line py-3 text-sm font-medium text-fg disabled:opacity-50"
                            >
                                Rest · Helfer
                            </button>
                        </div>

                        <button type="button" wire:click="closeHelper" class="mt-2.5 w-full rounded-xl border border-line py-2.5 text-sm font-medium text-dim">
                            Abbrechen
                        </button>
                    </div>
                </div>
            @endif

        @endif

    @endif

</div>

@script
<script>
    /*
     * Bridge zur WolfCash-App (nur in der App-WebView vorhanden):
     * TAP_TO_PAY_STATUS_REQUEST → TAP_TO_PAY_STATUS { available, supported?, activated?, message? }
     * TAP_TO_PAY_ACTIVATE       → (App: Admin-Freigabe, Apples Bedingungen, Anleitung) → TAP_TO_PAY_STATUS
     * TAP_TO_PAY_START          → TAP_TO_PAY_RESULT { requestId, outcome, message?, transactionCode? }
     */
    const bridge = window.ReactNativeWebView;

    if (bridge) {
        const send = (message) => bridge.postMessage(JSON.stringify(message));

        const onNativeMessage = (event) => {
            let message = event.detail;

            if (typeof message === 'string') {
                try {
                    message = JSON.parse(message);
                } catch {
                    return;
                }
            }

            if (! message || typeof message !== 'object') {
                return;
            }

            if (message.type === 'TAP_TO_PAY_STATUS') {
                $wire.nativeTapToPayStatus(
                    message.available === true,
                    message.message ? String(message.message) : null,
                    typeof message.supported === 'boolean' ? message.supported : null,
                    typeof message.activated === 'boolean' ? message.activated : null,
                );
            }

            if (message.type === 'TAP_TO_PAY_RESULT') {
                $wire.tapToPayFinished(
                    Number(message.requestId),
                    String(message.outcome ?? 'unknown'),
                    message.message ? String(message.message) : null,
                    message.transactionCode ? String(message.transactionCode) : null,
                );
            }
        };

        // Nach Seitenwechseln nur einen Listener behalten.
        if (window.__wolfcashCheckoutBridge) {
            window.removeEventListener('wolfcash-native-message', window.__wolfcashCheckoutBridge);
        }

        window.__wolfcashCheckoutBridge = onNativeMessage;
        window.addEventListener('wolfcash-native-message', onNativeMessage);

        $wire.on('tap-to-pay-start', ({ payment }) => {
            send({ type: 'TAP_TO_PAY_START', ...payment });
        });

        // „Erneut prüfen“ im Hinweis, wenn Tap to Pay nicht verfügbar ist.
        window.__wolfcashTapToPayRecheck = () => send({ type: 'TAP_TO_PAY_STATUS_REQUEST' });

        // Tap-to-Pay-Knopf, solange Apples Bedingungen nicht akzeptiert sind.
        window.__wolfcashTapToPayActivate = () => send({ type: 'TAP_TO_PAY_ACTIVATE' });

        $wire.on('tap-to-pay-recheck', () => window.__wolfcashTapToPayRecheck());

        send({ type: 'TAP_TO_PAY_STATUS_REQUEST' });
    }
</script>
@endscript
