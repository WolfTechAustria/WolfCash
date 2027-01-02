<div>
    @if($showCard)
        <section class="mb-6 flex flex-col gap-4 rounded-2xl border border-accent/40 bg-surface p-5 sm:flex-row sm:items-center">
            <div class="min-w-0 flex-1">
                <h2 class="font-display text-lg font-semibold">Einrichtung: {{ $finished }} von {{ $total }} erledigt</h2>
                <p class="mt-1 text-sm text-dim">
                    Noch offen: {{ collect($states)->filter(fn ($state) => $state === 'open')->keys()->map(fn ($key) => $steps[$key])->join(', ', ' und ') }}.
                </p>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface-2">
                    <div class="h-full rounded-full bg-accent" style="width: {{ round($finished / max(1, $total) * 100) }}%"></div>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="hide" wire:confirm="Hinweis ausblenden? Über den Button „Einrichtung“ oben kommst du jederzeit zurück." class="rounded-xl border border-line px-4 py-2 text-sm font-medium text-dim transition hover:border-accent hover:text-accent">
                    Ausblenden
                </button>
                <button type="button" wire:click="show" class="rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
                    {{ $finished > 0 ? 'Fortsetzen' : 'Starten' }}
                </button>
            </div>
        </section>
    @endif

    @if($open)
        <div
            class="fixed inset-0 z-50 flex items-stretch justify-center bg-black/60 sm:items-center sm:p-4"
            x-data="{ init() { document.body.style.overflow = 'hidden' }, destroy() { document.body.style.overflow = '' } }"
            x-on:keydown.escape.window="$wire.close()"
        >
            <div role="dialog" aria-modal="true" aria-labelledby="setup-dialog-title" class="flex h-dvh w-full flex-col overflow-hidden bg-surface sm:h-[85vh] sm:max-w-4xl sm:rounded-2xl sm:border sm:border-line">

                <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                    <div>
                        <h2 id="setup-dialog-title" class="font-display text-lg font-semibold">Einrichtung</h2>
                        <p class="text-xs text-dim md:hidden">
                            Schritt {{ array_search($step, array_keys($steps), true) + 1 }} von {{ count($steps) }}
                        </p>
                    </div>
                    <button type="button" wire:click="close" class="rounded-lg border border-line px-3 py-1.5 text-sm transition hover:border-accent hover:text-accent">Schließen</button>
                </div>

                <div class="flex min-h-0 flex-1 flex-col md:flex-row">
                    <nav aria-label="Schritte" class="flex shrink-0 gap-1 overflow-x-auto border-b border-line p-2 md:w-60 md:flex-col md:overflow-y-auto md:border-b-0 md:border-r md:p-3">
                        @foreach($steps as $key => $label)
                            @php
                                $state = $states[$key] ?? null;
                                $current = $key === $step;
                            @endphp
                            <button
                                type="button"
                                wire:key="setup-nav-{{ $key }}"
                                wire:click="goTo('{{ $key }}')"
                                @if($current) aria-current="step" x-init="$el.scrollIntoView({ block: 'nearest', inline: 'center' })" @endif
                                class="flex shrink-0 items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm transition {{ $current ? 'bg-surface-2 font-semibold' : 'text-dim hover:bg-surface-2 hover:text-fg' }}"
                            >
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $state === 'done' ? 'bg-free/15 text-free' : ($current ? 'bg-accent text-accent-ink' : 'border border-line') }}">
                                    {{ $state === 'done' ? '✓' : ($state === 'skipped' ? '–' : $loop->iteration) }}
                                </span>
                                <span class="whitespace-nowrap">
                                    {{ $label }}
                                    @if($state === 'done')
                                        <span class="sr-only">(erledigt)</span>
                                    @elseif($state === 'skipped')
                                        <span class="block text-xs font-normal text-dim">nicht benötigt</span>
                                    @endif
                                </span>
                            </button>
                        @endforeach
                    </nav>

                    <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                        @livewire($component, [], key('setup-step-'.$step))
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
