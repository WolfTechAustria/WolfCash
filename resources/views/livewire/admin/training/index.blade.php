<div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Trainingsmodus</h1>
        <p class="mt-1 text-sm text-dim">
            Zum Einschulen der Kellner: Ein Gerät im Trainingsmodus boniert und kassiert wie gewohnt, aber nichts
            davon zählt. Bons werden als „TRAINING – NICHT ZUBEREITEN“ gedruckt, Kartenzahlung ist gesperrt, und
            Berichte, Tagesabschluss, Kassensturz, Bestand und Helfer-Kontingente bleiben unberührt.
            Trainingsdaten werden beim Tagesabschluss gelöscht.
        </p>
    </div>

    @if(session('trainingPurged'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free/10 px-4 py-3 text-sm text-free">
            {{ session('trainingPurged') }}
        </div>
    @endif

    <section class="mb-6 rounded-2xl border border-line bg-surface">
        <h2 class="border-b border-line px-5 py-3 font-display text-lg font-semibold">Geräte</h2>

        @forelse($devices as $device)
            <div wire:key="training-device-{{ $device->id }}" class="flex items-center justify-between gap-4 border-b border-line px-5 py-3 last:border-b-0">
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $device->name }}</p>
                    @if($device->training_mode)
                        <p class="text-xs font-semibold text-amber-500">Trainingsmodus</p>
                    @else
                        <p class="text-xs text-dim">Normalbetrieb</p>
                    @endif
                </div>
                <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                    <input
                        type="checkbox"
                        wire:click="toggle({{ $device->id }})"
                        @checked($device->training_mode)
                        aria-label="Trainingsmodus für {{ $device->name }}"
                        class="peer sr-only"
                    >
                    <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-amber-500 peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                    <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                </label>
            </div>
        @empty
            <p class="px-5 py-4 text-sm text-dim">{{ auth()->user()?->isClubPaused() ? 'Dein Verein ist gerade pausiert. Geräte kannst du umstellen, sobald er kassiert.' : 'Keine freigegebenen Geräte.' }}</p>
        @endforelse
    </section>

    <section class="rounded-2xl border border-line bg-surface p-5">
        <h2 class="font-display text-lg font-semibold">Trainingsdaten</h2>
        <p class="mt-1 text-sm text-dim">
            {{ $summary['orders'] }} Bestellungen, {{ $summary['payments'] }} Zahlungen,
            {{ number_format($summary['amount'], 2, ',', '.') }} € gebucht.
        </p>

        @if($canPurge)
            <button
                type="button"
                wire:click="purge"
                wire:confirm="Alle Trainingsbestellungen und -zahlungen löschen?"
                class="mt-4 rounded-xl border border-occupied/50 px-4 py-2 text-sm font-medium text-occupied transition hover:bg-occupied/10"
            >
                Trainingsdaten löschen
            </button>
        @endif
    </section>
</div>
