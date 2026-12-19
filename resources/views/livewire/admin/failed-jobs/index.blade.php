<div class="mx-auto max-w-5xl">

    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex items-center gap-3">
            <a
                href="{{ route('admin.dashboard') }}"
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-line text-dim transition hover:border-accent hover:text-accent"
                aria-label="Zurück zur Übersicht"
            >
                ←
            </a>
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight">Fehlgeschlagene Jobs</h1>
                <p class="mt-1 text-sm text-dim">
                    Hintergrundaufgaben (Druck, Live-Updates, Zahlungsabgleich …), die auch nach allen Versuchen nicht geklappt haben.
                </p>
            </div>
        </div>

        @if($total > 0)
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    wire:click="retryAll"
                    wire:confirm="Alle {{ $total }} Jobs erneut versuchen?"
                    class="rounded-full border border-line px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent"
                >
                    Alle erneut versuchen
                </button>
                <button
                    type="button"
                    wire:click="flush"
                    wire:confirm="Alle {{ $total }} fehlgeschlagenen Jobs endgültig löschen?"
                    class="rounded-full border border-occupied/40 px-4 py-2 text-sm font-medium text-occupied transition hover:bg-occupied/10"
                >
                    Alle löschen
                </button>
            </div>
        @endif
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free-soft px-4 py-3 text-sm text-free">{{ session('success') }}</div>
    @endif

    @error('failedJobs')
        <div class="mb-4 rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-3 text-sm text-occupied">{{ $message }}</div>
    @enderror

    @if($jobs === [])
        <div class="rounded-2xl border border-line bg-surface px-4 py-10 text-center text-dim">
            Keine fehlgeschlagenen Jobs.
        </div>
    @else
        @if($total > count($jobs))
            <p class="mb-2 text-sm text-dim">Angezeigt: die neuesten {{ count($jobs) }} von {{ $total }}.</p>
        @endif

        <div class="overflow-hidden rounded-2xl border border-line bg-surface">
            @foreach($jobs as $job)
                @php $isOpen = in_array($job['id'], $expanded, true); @endphp

                <div wire:key="failed-job-{{ $job['id'] }}" class="border-b border-line last:border-b-0">
                    <div class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-start sm:justify-between">
                        <button type="button" wire:click="toggle('{{ $job['id'] }}')" class="min-w-0 flex-1 text-left">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="font-semibold">{{ $job['name'] }}</span>
                                @if($job['queue'] !== '')
                                    <span class="rounded-full bg-surface-2 px-2 py-0.5 text-xs text-dim">{{ $job['queue'] }}</span>
                                @endif
                                <span class="text-xs tabular-nums text-dim">{{ $job['failed_at']?->format('d.m.Y H:i:s') ?? '–' }}</span>
                            </div>
                            <p class="mt-1 text-sm text-occupied {{ $isOpen ? 'break-words' : 'truncate' }}">{{ $job['message'] !== '' ? $job['message'] : 'Keine Fehlermeldung gespeichert' }}</p>
                            <p class="mt-1 text-xs text-dim">{{ $isOpen ? 'Details ausblenden' : 'Details anzeigen' }}</p>
                        </button>

                        <div class="flex shrink-0 gap-2">
                            <button
                                type="button"
                                wire:click="retry('{{ $job['id'] }}')"
                                class="rounded-full border border-line px-3 py-1.5 text-xs font-medium transition hover:border-accent hover:text-accent"
                            >
                                Erneut versuchen
                            </button>
                            <button
                                type="button"
                                wire:click="forget('{{ $job['id'] }}')"
                                wire:confirm="Diesen Job endgültig löschen?"
                                class="rounded-full border border-occupied/40 px-3 py-1.5 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                            >
                                Löschen
                            </button>
                        </div>
                    </div>

                    @if($isOpen)
                        <div class="px-4 pb-4">
                            <p class="mb-1 text-xs text-dim">ID {{ $job['id'] }}</p>
                            <pre class="max-h-80 overflow-auto whitespace-pre-wrap rounded-xl bg-ink p-3 font-mono text-xs text-dim">{{ $job['exception'] }}</pre>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
