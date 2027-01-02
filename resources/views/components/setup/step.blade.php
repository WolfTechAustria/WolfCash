{{-- Rahmen eines Schritts: Titel, Inhalt, Zurück / Nicht benötigt / Weiter --}}
@props(['title', 'text' => null, 'first' => false, 'skippable' => false])

<div class="flex min-h-0 flex-1 flex-col">
    <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5">
        <h3 class="font-display text-lg font-semibold">{{ $title }}</h3>
        @if($text)
            <p class="mt-1 text-sm text-dim">{{ $text }}</p>
        @endif

        <div class="mt-4 space-y-4">{{ $slot }}</div>
    </div>

    <div class="flex flex-wrap items-center gap-2 border-t border-line px-5 py-3">
        @unless($first)
            <button type="button" wire:click="$dispatch('setup-back')" class="rounded-xl border border-line px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent">
                Zurück
            </button>
        @endunless

        <span class="flex-1"></span>

        @isset($actions)
            {{ $actions }}
        @else
            @if($skippable)
                <button type="button" wire:click="skip" wire:loading.attr="disabled" class="rounded-xl px-3 py-2 text-sm font-medium text-dim transition hover:text-fg">
                    Nicht benötigt
                </button>
            @endif
            <button type="button" wire:click="next" wire:loading.attr="disabled" class="rounded-xl bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-60">
                Weiter
            </button>
        @endisset
    </div>
</div>
