<div wire:poll.15s.keep-alive class="px-4 py-4 sm:px-6">

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Ausgabe</h1>

        <div class="flex items-center gap-2">
            @if($stations->isNotEmpty())
                <select
                    wire:model.live="station"
                    class="min-h-[3rem] rounded-2xl border-2 border-line bg-surface px-3 font-semibold"
                    aria-label="Station"
                >
                    <option value="">Alle Stationen</option>
                    @foreach($stations as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            @endif

            <a
                href="{{ route('production.index', array_filter(['station' => $station])) }}"
                class="flex min-h-[3rem] items-center rounded-2xl border-2 border-line bg-surface px-4 font-semibold"
            >
                Küchenmonitor
            </a>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-dim">In Arbeit ({{ $preparing->count() }})</h2>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @forelse($preparing as $ticket)
                    <div wire:key="prep-{{ $ticket->id }}" class="flex flex-col rounded-2xl border border-line bg-surface p-3">
                        <div class="font-display text-4xl font-semibold tabular-nums">{{ $ticket->number }}</div>
                        <div class="mb-2 text-xs text-dim">
                            {{ $ticket->table?->name ?: 'Tisch '.$ticket->table?->number }} · {{ $ticket->created_at->format('H:i') }}
                        </div>
                        <ul class="mb-3 flex-1 text-sm">
                            @foreach($ticket->items->filter(fn ($item) => $item->open_quantity > 0) as $item)
                                <li>{{ $item->open_quantity }}x {{ $item->product?->name }}</li>
                            @endforeach
                        </ul>
                        <button
                            type="button"
                            wire:click="markReady({{ $ticket->id }})"
                            class="min-h-[3rem] rounded-xl bg-accent font-semibold text-accent-ink active:scale-[0.98]"
                        >
                            Fertig
                        </button>
                    </div>
                @empty
                    <p class="col-span-full text-sm text-dim">Keine offenen Abholnummern.</p>
                @endforelse
            </div>
        </section>

        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-free">Abholbereit ({{ $ready->count() }})</h2>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @forelse($ready as $ticket)
                    <div wire:key="ready-{{ $ticket->id }}" class="flex flex-col rounded-2xl border-2 border-free bg-free/10 p-3">
                        <div class="font-display text-4xl font-semibold tabular-nums text-free">{{ $ticket->number }}</div>
                        <div class="mb-3 text-xs text-dim">seit {{ $ticket->ready_at?->format('H:i') }}</div>
                        <button
                            type="button"
                            wire:click="markCollected({{ $ticket->id }})"
                            class="min-h-[3rem] rounded-xl bg-free font-semibold text-white active:scale-[0.98]"
                        >
                            Abgeholt
                        </button>
                        <button
                            type="button"
                            wire:click="undo({{ $ticket->id }})"
                            class="mt-2 text-xs font-medium text-dim underline"
                        >
                            Zurück in Arbeit
                        </button>
                    </div>
                @empty
                    <p class="col-span-full text-sm text-dim">Nichts abholbereit.</p>
                @endforelse
            </div>

            @if($collected->isNotEmpty())
                <h2 class="mb-2 mt-6 text-sm font-semibold uppercase tracking-wide text-dim">Zuletzt abgeholt</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach($collected as $ticket)
                        <button
                            type="button"
                            wire:key="done-{{ $ticket->id }}"
                            wire:click="undo({{ $ticket->id }})"
                            wire:confirm="Nummer {{ $ticket->number }} wieder als abholbereit anzeigen?"
                            class="rounded-xl border border-line px-3 py-1.5 font-display font-semibold tabular-nums text-dim"
                        >
                            {{ $ticket->number }}
                        </button>
                    @endforeach
                </div>
            @endif
        </section>

    </div>
</div>
