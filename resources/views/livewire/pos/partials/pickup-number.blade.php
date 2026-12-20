{{-- Abholnummer nach dem Bonieren (Tisch/Kasse mit Schalter „Abholnummer“) --}}
@if($pickupNumber)
    <div
        wire:key="pickup-number-{{ $pickupNumber }}"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
        wire:click="closePickupNumber"
    >
        <div class="w-full max-w-sm rounded-3xl border-2 border-accent bg-surface p-8 text-center shadow-2xl">
            <p class="text-sm font-semibold uppercase tracking-widest text-dim">Abholnummer</p>
            <p class="my-3 font-display text-8xl font-bold tabular-nums text-accent">{{ $pickupNumber }}</p>
            <p class="mb-6 text-sm text-dim">Dem Gast sagen – sie erscheint auf der Abholanzeige.</p>
            <button
                type="button"
                class="min-h-[3rem] w-full rounded-2xl bg-accent font-semibold text-accent-ink"
            >
                OK
            </button>
        </div>
    </div>
@endif
