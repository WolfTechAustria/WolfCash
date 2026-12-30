{{--
    Hinweis zum Abschöpfen. Geprüft wird beim Öffnen der Seite und nach
    jeder Barzahlung; nachgefragt nur, solange das Popup offen ist, damit
    es nach der Buchung durch den Kassier verschwindet.
--}}
<div>
    @if($amount !== null)
        <div
            wire:key="cash-skim-reminder"
            wire:poll.10s
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="cash-skim-title"
            class="fixed inset-0 z-[9970] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
            x-init="navigator.vibrate?.([200, 100, 200])"
        >
            <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-center text-fg shadow-xl">
                <span class="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent">
                    <flux:icon.banknotes class="size-6" />
                </span>

                <p id="cash-skim-title" class="font-display text-lg font-semibold">Bitte Bargeld abschöpfen</p>

                <p class="mt-1 font-display text-3xl font-semibold tabular-nums">{{ number_format($amount, 2, ',', '.') }} €</p>

                <p class="mt-2 text-sm text-dim">
                    So viel Bargeld ist laut System in deiner Geldtasche, inklusive Wechselgeld.
                    Bring bitte einen Teil davon zum Kassier. Er bucht die Abschöpfung.
                </p>

                <button
                    type="button"
                    wire:click="later"
                    wire:loading.attr="disabled"
                    class="mt-6 w-full rounded-xl bg-accent px-4 py-3 text-sm font-semibold text-accent-ink transition hover:opacity-90 disabled:opacity-60"
                >
                    Später erinnern
                </button>
            </div>
        </div>
    @endif
</div>
