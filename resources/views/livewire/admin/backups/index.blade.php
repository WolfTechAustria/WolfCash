@php
    $bytes = function (int $value): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $value > 0 ? min(count($units) - 1, (int) floor(log($value, 1024))) : 0;

        return number_format($value / (1024 ** $power), $power >= 2 ? 1 : 0, ',', '.').' '.$units[$power];
    };

    $lastSuccess = $status['last_success_at'];
    $lastFailed = $status['last_error'] && (! $lastSuccess || $status['last_error_at']?->gt($lastSuccess));
@endphp

<div class="mx-auto max-w-5xl">

    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Datensicherung</h1>
            <p class="mt-1 text-sm text-dim">
                Jede Nacht um 04:00 wird die Datenbank automatisch gesichert. Die letzten {{ $keep }} Sicherungen bleiben auf dem Server.
            </p>
        </div>

        <button
            type="button"
            wire:click="create"
            wire:loading.attr="disabled"
            wire:target="create"
            class="shrink-0 rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-50"
        >
            <span wire:loading.remove wire:target="create">Jetzt sichern</span>
            <span wire:loading wire:target="create">Wird gesichert …</span>
        </button>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free-soft px-4 py-3 text-sm text-free">{{ session('success') }}</div>
    @endif

    @error('backups')
        <div class="mb-4 rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-3 text-sm text-occupied">{{ $message }}</div>
    @enderror

    @if($lastFailed)
        <div class="mb-4 rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-3 text-sm text-occupied">
            Letzte Sicherung fehlgeschlagen ({{ $status['last_error_at']?->format('d.m.Y H:i') }}): {{ $status['last_error'] }}
        </div>
    @endif

    @if($backups === [])
        <div class="rounded-2xl border border-line bg-surface px-4 py-10 text-center text-dim">
            Noch keine Sicherung vorhanden.
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-line bg-surface">
            @foreach($backups as $backup)
                <div wire:key="backup-{{ $backup['name'] }}" class="border-b border-line px-4 py-3 last:border-b-0">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold tabular-nums">{{ $backup['created_at']->format('d.m.Y H:i') }}</p>
                            <p class="truncate text-xs text-dim">{{ $backup['name'] }} · {{ $bytes($backup['size']) }}</p>
                        </div>

                        <div class="flex shrink-0 flex-wrap gap-2">
                            <button
                                type="button"
                                wire:click="download('{{ $backup['name'] }}')"
                                class="rounded-full border border-line px-3 py-1.5 text-xs font-medium transition hover:border-accent hover:text-accent"
                            >
                                Herunterladen
                            </button>
                            <button
                                type="button"
                                wire:click="toggleMail('{{ $backup['name'] }}')"
                                class="rounded-full border border-line px-3 py-1.5 text-xs font-medium transition hover:border-accent hover:text-accent"
                            >
                                Per E-Mail senden
                            </button>
                            <button
                                type="button"
                                wire:click="delete('{{ $backup['name'] }}')"
                                wire:confirm="Sicherung vom {{ $backup['created_at']->format('d.m.Y H:i') }} endgültig löschen?"
                                class="rounded-full border border-occupied/40 px-3 py-1.5 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                            >
                                Löschen
                            </button>
                        </div>
                    </div>

                    @if($mailFor === $backup['name'])
                        <div class="mt-3 rounded-xl border border-line bg-surface-2 p-3">
                            @if(! $mailConfigured)
                                <p class="text-sm text-occupied">
                                    E-Mail ist noch nicht eingerichtet. Den Mailserver unter
                                    <span class="font-medium">Einstellungen → E-Mail</span> eintragen.
                                </p>
                            @elseif($backup['size'] > $mailMaxBytes)
                                <p class="text-sm text-occupied">Die Sicherung ist größer als 10 MB und kann nicht per E-Mail verschickt werden. Bitte herunterladen.</p>
                            @else
                                <form wire:submit="send" class="flex flex-col gap-2">
                                    <div>
                                        <label for="backup-mail" class="text-xs text-dim">Empfänger (mehrere durch Komma getrennt)</label>
                                        <input
                                            id="backup-mail"
                                            type="text"
                                            inputmode="email"
                                            wire:model="recipients"
                                            class="mt-1 w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm"
                                        >
                                        @error('recipients')
                                            <p class="mt-1 text-sm text-occupied">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <p class="text-xs text-dim">Die Sicherung enthält alle Daten der Kasse. Nur an vertrauenswürdige Adressen senden.</p>
                                    <button
                                        type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="send"
                                        class="self-start rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-50"
                                    >
                                        <span wire:loading.remove wire:target="send">Senden</span>
                                        <span wire:loading wire:target="send">Wird gesendet …</span>
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <p class="mt-4 text-sm text-dim">
        Wiederherstellen ist aus Sicherheitsgründen nur auf dem Server möglich – siehe Anleitung, Abschnitt „Datensicherung“.
    </p>
</div>
