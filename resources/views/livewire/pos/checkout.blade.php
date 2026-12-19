<div class="mx-auto max-w-3xl px-4 pb-10 pt-4 sm:px-6">

    {{-- Kurzes Popup nach erfolgreicher Kartenzahlung --}}
    <div
        x-data="{ amount: null, timer: null }"
        x-on:card-payment-succeeded.window="
            amount = $event.detail.amount;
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
                            {{ number_format((float) $pendingCardPayment->amount, 2, ',', '.') }} €
                        </p>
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
                    <p class="text-xs font-medium uppercase tracking-wide text-dim">Offen</p>
                    <p class="font-display text-lg font-semibold tabular-nums text-occupied">{{ number_format($this->openAmount, 2, ',', '.') }} €</p>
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
                                <p class="truncate font-medium">{{ $openQuantity }}× {{ $item->product->name }}</p>
                                @if($item->note)
                                    <p class="text-xs text-dim">Notiz: {{ $item->note }}</p>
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
                                    <p class="truncate font-medium">{{ $quantity }}× {{ $item->product->name }}</p>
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
                            <span class="text-dim">{{ $payment->created_at->format('H:i') }} · {{ \App\Models\Payment::methodLabel($payment->payment_method) }}</span>

                            <div class="flex items-center gap-3">
                                <span class="font-medium tabular-nums">{{ number_format($payment->amount, 2, ',', '.') }} €</span>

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
                $tapToPay = $cardPaymentEnabled && $tapToPayAvailable;
                // Terminal-Knöpfe auch ohne Terminal zeigen, solange es keine
                // Alternative gibt: der Hinweis erklärt dann, was fehlt.
                $reader = $cardPaymentEnabled && ($this->cardReaderAvailable || ! $tapToPay);
            @endphp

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
                @if($tapToPay)
                    <button
                        wire:click="startSelectedCardPayment('tap_to_pay')"
                        class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98]"
                    >
                        Auswahl · Tap to Pay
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
                @if($tapToPay)
                    <button
                        wire:click="startRemainingCardPayment('tap_to_pay')"
                        class="rounded-xl border border-line py-3 text-sm font-medium text-fg transition active:scale-[0.98]"
                    >
                        Rest · Tap to Pay
                    </button>
                @endif

            </div>

            @if($cardPaymentEnabled && ! $tapToPay && $tapToPayUnavailableReason)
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

        @endif

    @endif

</div>

@script
<script>
    /*
     * Bridge zur WolfCash-App (nur in der App-WebView vorhanden):
     * TAP_TO_PAY_STATUS_REQUEST → TAP_TO_PAY_STATUS { available }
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

        send({ type: 'TAP_TO_PAY_STATUS_REQUEST' });
    }
</script>
@endscript
