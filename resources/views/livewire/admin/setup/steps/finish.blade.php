<div class="flex min-h-0 flex-1 flex-col">
    @php
        $open = collect($states)->filter(fn ($state) => $state === 'open');
    @endphp
    <x-setup.step :title="$open->isEmpty() ? 'Alles eingerichtet' : 'Fast fertig'">

        @if($open->isNotEmpty())
            <p class="rounded-xl border border-accent/40 px-4 py-2.5 text-sm">
                Noch offen: {{ $open->keys()->map(fn ($key) => $steps[$key])->join(', ', ' und ') }}. Tippe den Schritt in der Liste an, um ihn nachzuholen.
            </p>
        @endif

        @unless($paused)
            <div class="rounded-xl bg-surface-2/60 p-4">
                <p class="text-sm font-medium">Probebestellung machen</p>
                <p class="mt-1 text-sm text-dim">
                    Schalte ein Gerät in den Trainingsmodus und boniere einmal quer durch die Karte. So siehst du, ob jeder Bon
                    am richtigen Platz herauskommt, ohne dass Umsatz entsteht.
                </p>
                <a href="{{ route('admin.training') }}" class="mt-3 inline-block rounded-lg border border-accent/40 px-4 py-2 text-sm font-semibold text-accent transition hover:bg-accent/10 disabled:opacity-60">Trainingsmodus öffnen</a>
            </div>
        @endunless

        @if($suggestions)
            <div>
                <p class="mb-2 text-sm font-medium">Noch sinnvoll</p>
                <ul class="divide-y divide-line rounded-xl border border-line">
                    @foreach($suggestions as [$label, $text, $url])
                        <li>
                            <a href="{{ $url }}" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm transition hover:text-accent">
                                <span><span class="font-medium">{{ $label }}</span><span class="block text-xs text-dim">{{ $text }}</span></span>
                                <span aria-hidden="true">→</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-slot:actions>
            <button type="button" wire:click="close" class="rounded-xl bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">Fertig</button>
        </x-slot:actions>
    </x-setup.step>
</div>
