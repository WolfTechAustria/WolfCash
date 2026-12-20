@if($showDepositReturn)
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="deposit-return-title"
        class="fixed inset-0 z-[9999] flex items-end justify-center bg-black/80 sm:items-center sm:p-4"
        wire:keydown.escape.window="closeDepositReturn"
    >
        <button type="button" wire:click="closeDepositReturn" class="absolute inset-0 z-0 cursor-default" aria-label="Schließen"></button>

        <div class="relative z-10 w-full max-w-md rounded-t-3xl border border-line bg-ink-soft p-5 shadow-2xl sm:rounded-3xl">
            <p id="deposit-return-title" class="font-display text-lg font-semibold">Pfandrückgabe</p>
            <p class="mt-1 text-sm text-dim">
                Wird mit der Bestellung verrechnet. Ohne weitere Artikel wird der Betrag beim Abrechnen bar ausbezahlt.
            </p>

            @if($this->depositProducts->count() > 1)
                <div class="mt-4 flex flex-col gap-2">
                    @foreach($this->depositProducts as $deposit)
                        <button
                            type="button"
                            wire:key="deposit-return-{{ $deposit->id }}"
                            wire:click="$set('depositReturnProductId', {{ $deposit->id }})"
                            @class([
                                'flex items-center justify-between rounded-xl border px-4 py-3 text-left text-sm font-medium transition',
                                'border-accent bg-accent/10 text-accent' => (int) $depositReturnProductId === $deposit->id,
                                'border-line text-fg' => (int) $depositReturnProductId !== $deposit->id,
                            ])
                        >
                            <span>{{ $deposit->name }}</span>
                            <span class="tabular-nums">{{ number_format((float) $deposit->price, 2, ',', '.') }} €</span>
                        </button>
                    @endforeach
                </div>
            @else
                <p class="mt-4 text-sm font-medium">
                    {{ $this->depositProducts->first()?->name }} ·
                    {{ number_format((float) $this->depositProducts->first()?->price, 2, ',', '.') }} €
                </p>
            @endif

            <label class="mt-4 block text-sm font-medium" for="deposit-return-quantity">Anzahl zurückgegeben</label>
            <div class="mt-1 flex items-center gap-2">
                <button type="button" wire:click="$set('depositReturnQuantity', '{{ max(1, (int) $depositReturnQuantity - 1) }}')" class="flex h-11 w-11 items-center justify-center rounded-full bg-surface-2 text-lg">−</button>
                <input
                    id="deposit-return-quantity"
                    type="text"
                    inputmode="numeric"
                    wire:model.live.debounce.300ms="depositReturnQuantity"
                    class="w-20 rounded-lg border border-line bg-surface-2 py-2 text-center font-display text-lg font-semibold tabular-nums focus:border-accent focus:outline-none"
                >
                <button type="button" wire:click="$set('depositReturnQuantity', '{{ min(999, (int) $depositReturnQuantity + 1) }}')" class="flex h-11 w-11 items-center justify-center rounded-full bg-accent text-lg text-accent-ink">+</button>
            </div>

            @error('depositReturn')
                <p class="mt-2 text-sm text-occupied">{{ $message }}</p>
            @enderror

            <div class="mt-5 grid grid-cols-2 gap-2.5">
                <button type="button" wire:click="closeDepositReturn" class="rounded-xl border border-line py-3 text-sm font-medium text-dim">
                    Abbrechen
                </button>
                <button type="button" wire:click="addDepositReturn" class="rounded-xl bg-accent py-3 text-sm font-semibold text-accent-ink">
                    In den Warenkorb
                </button>
            </div>
        </div>
    </div>
@endif
