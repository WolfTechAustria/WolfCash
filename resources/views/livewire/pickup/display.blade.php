{{-- Abholanzeige: Live über Reverb, Polling als Rückfall (blendet auch abgelaufene Nummern aus) --}}
<div wire:poll.10s.keep-alive class="flex h-screen flex-col p-6">

    <header class="mb-6 flex items-baseline justify-between">
        <h1 class="font-display text-4xl font-semibold tracking-tight">Abholung</h1>
        @if($stationName)
            <span class="text-2xl text-dim">{{ $stationName }}</span>
        @endif
    </header>

    <div class="grid min-h-0 flex-1 grid-cols-5 gap-6">

        <section class="col-span-2 flex min-h-0 flex-col rounded-3xl border border-line bg-surface p-6">
            <h2 class="mb-5 text-3xl font-semibold text-dim">In Arbeit</h2>

            <div class="flex flex-wrap content-start gap-4 overflow-hidden">
                @forelse($preparing as $ticket)
                    <span wire:key="prep-{{ $ticket->id }}" class="min-w-[5ch] rounded-2xl bg-surface-2 px-5 py-3 text-center font-display text-5xl font-semibold tabular-nums text-dim">
                        {{ $ticket->number }}
                    </span>
                @empty
                    <p class="text-xl text-dim">–</p>
                @endforelse
            </div>
        </section>

        <section class="col-span-3 flex min-h-0 flex-col rounded-3xl border-2 border-free bg-free/10 p-6">
            <h2 class="mb-5 text-3xl font-semibold text-free">Abholbereit</h2>

            <div class="flex flex-wrap content-start gap-5 overflow-hidden">
                @forelse($ready as $ticket)
                    <span wire:key="ready-{{ $ticket->id }}" class="min-w-[4ch] animate-[pulse_1.2s_ease-in-out_3] rounded-3xl bg-free px-7 py-4 text-center font-display text-7xl font-bold tabular-nums text-white">
                        {{ $ticket->number }}
                    </span>
                @empty
                    <p class="text-xl text-dim">Noch nichts abholbereit</p>
                @endforelse
            </div>
        </section>

    </div>
</div>
