{{-- keep-alive: auch als Hintergrund-Tab weiter abgleichen --}}
<div wire:poll.15s.keep-alive class="px-4 py-4 sm:px-6">

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a
                href="{{ route('production.index', array_filter(['station' => $station])) }}"
                class="flex min-h-[3rem] items-center gap-2 rounded-2xl border-2 border-line bg-surface px-4 font-semibold text-dim"
            >
                <span aria-hidden="true">&larr;</span> Monitor
            </a>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Artikel</h1>
        </div>

        @if($blockedCount > 0)
            <span class="rounded-xl bg-occupied-soft px-3 py-1.5 text-sm font-semibold text-occupied">
                {{ $blockedCount }} gesperrt
            </span>
        @endif
    </div>

    {{-- Stationsfilter wie am Monitor --}}
    <div class="scrollbar-none mb-4 flex gap-2.5 overflow-x-auto pb-1">
        <button
            type="button"
            wire:click="selectStation(null)"
            class="min-h-[3rem] shrink-0 rounded-2xl border-2 px-5 text-base font-semibold transition
                {{ $station === null ? 'border-accent bg-accent text-accent-ink' : 'border-line bg-surface text-dim' }}"
        >
            Alle
        </button>

        @foreach($stations as $productionStation)
            <button
                type="button"
                wire:key="station-{{ $productionStation->id }}"
                wire:click="selectStation({{ $productionStation->id }})"
                class="min-h-[3rem] shrink-0 rounded-2xl border-2 px-5 text-base font-semibold transition
                    {{ $station === $productionStation->id ? 'border-accent bg-accent text-accent-ink' : 'border-line bg-surface text-dim' }}"
            >
                {{ $productionStation->name }}
            </button>
        @endforeach
    </div>

    <input
        type="search"
        wire:model.live.debounce.300ms="search"
        placeholder="Artikel suchen"
        class="mb-6 min-h-[3rem] w-full rounded-2xl border-2 border-line bg-surface px-4 text-base"
    >

    <div class="space-y-6">
        @forelse($categories as $category)
            <section wire:key="category-{{ $category->id }}">
                <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-dim">{{ $category->name }}</h2>

                <div class="divide-y divide-line rounded-2xl border-2 border-line bg-surface">
                    @foreach($category->products as $product)
                        @php
                            $blocked = $product->isBlocked();
                            $unlimited = $product->isUnlimited();
                            $left = $remaining[$product->id] ?? null;
                        @endphp

                        <div
                            wire:key="article-{{ $product->id }}"
                            class="flex flex-wrap items-center gap-3 px-4 py-3 {{ $blocked ? 'bg-occupied-soft' : '' }}"
                        >
                            <div class="min-w-[10rem] flex-1">
                                <p class="text-lg font-semibold {{ $blocked ? 'text-dim line-through' : '' }}">{{ $product->name }}</p>

                                <p class="mt-0.5 text-sm font-semibold">
                                    @if($blocked)
                                        <span class="text-occupied">Gesperrt seit {{ $product->blocked_at->format('H:i') }}</span>
                                    @elseif($unlimited)
                                        <span class="text-free">Unbegrenzt</span>
                                    @elseif($left === 0)
                                        <span class="text-occupied">Ausverkauft</span>
                                    @else
                                        <span class="{{ $left <= 5 ? 'text-accent' : 'text-free' }}">Noch {{ $left }} frei</span>
                                    @endif
                                </p>
                            </div>

                            {{-- Bestand: −/+ zählt, Zahl eintippen setzt, ∞ = unbegrenzt --}}
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    wire:click="decrease({{ $product->id }})"
                                    @disabled($unlimited || (int) $product->available_quantity === 0)
                                    aria-label="Bestand verringern"
                                    class="size-12 rounded-xl border-2 border-line text-xl font-bold disabled:opacity-30"
                                >&minus;</button>

                                <input
                                    type="text"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    value="{{ $unlimited ? '' : $product->available_quantity }}"
                                    placeholder="&infin;"
                                    aria-label="Bestand {{ $product->name }}"
                                    wire:change="setQuantity({{ $product->id }}, $event.target.value)"
                                    class="h-12 w-20 rounded-xl border-2 border-line bg-surface text-center text-lg font-semibold"
                                >

                                <button
                                    type="button"
                                    wire:click="increase({{ $product->id }})"
                                    @disabled($unlimited)
                                    aria-label="Bestand erhöhen"
                                    class="size-12 rounded-xl border-2 border-line text-xl font-bold disabled:opacity-30"
                                >+</button>

                                <button
                                    type="button"
                                    wire:click="setUnlimited({{ $product->id }})"
                                    @disabled($unlimited)
                                    aria-label="Unbegrenzt"
                                    title="Unbegrenzt"
                                    class="size-12 rounded-xl border-2 border-line text-xl font-bold disabled:opacity-30"
                                >&infin;</button>
                            </div>

                            @if($blocked)
                                <button
                                    type="button"
                                    wire:click="unblock({{ $product->id }})"
                                    class="min-h-[3rem] min-w-[8.5rem] rounded-xl bg-accent px-4 font-bold text-accent-ink"
                                >
                                    Freigeben
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="block({{ $product->id }})"
                                    class="min-h-[3rem] min-w-[8.5rem] rounded-xl border-2 border-occupied px-4 font-bold text-occupied"
                                >
                                    Sperren
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="rounded-2xl border-2 border-dashed border-line px-6 py-16 text-center">
                <p class="text-lg font-medium text-dim">Keine Artikel gefunden.</p>
            </div>
        @endforelse
    </div>

    <p class="mt-6 text-sm text-dim">
        Sperren werden beim Tagesabschluss automatisch aufgehoben. Jede Änderung steht im Aktivitätsprotokoll.
    </p>
</div>
