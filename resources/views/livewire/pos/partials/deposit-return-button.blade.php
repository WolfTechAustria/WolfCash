@if($this->depositProducts->isNotEmpty())
    <button
        type="button"
        wire:click="openDepositReturn"
        class="mb-2 w-full rounded-xl border border-dashed border-line py-2.5 text-sm font-medium text-fg transition hover:border-accent hover:text-accent"
    >
        ↩ Pfandrückgabe
    </button>
@endif
