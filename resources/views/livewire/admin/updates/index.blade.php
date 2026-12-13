@php
    use App\Services\UpdateManager;

    $state = $status['state'];
    $result = $status['result'];
    $short = fn (?array $commit) => $commit ? substr($commit['sha'], 0, 7) : '–';

    // Installierte Version: Release-Nummer; ein Zwischenstand danach
    // (Entwicklungsserver auf einem Branch) bekommt "+N Änderungen".
    $installed = $status['current_version'] ?? $short($status['current']);
    $ahead = $status['current_version'] ? $status['current_ahead'] : 0;

    $formatDate = function (?string $date) {
        if (! $date) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($date)
                ->timezone(config('app.timezone'))
                ->format('d.m.Y H:i');
        } catch (\Throwable) {
            return null;
        }
    };

    // Läuft eine Installation (angefordert oder schon gestartet)? Dann
    // übernimmt das Lade-Overlay; Livewire pollt nicht, weil die Kasse
    // im Wartungsmodus 503 liefert und Livewire das als Fehler anzeigen würde.
    $installing = $state === UpdateManager::STATE_INSTALLING
        || ($pendingRequest['action'] ?? null) === UpdateManager::ACTION_INSTALL;
@endphp

<div
    class="mx-auto max-w-3xl"
    @if($installing)
    @elseif($busy) wire:poll.3s
    @else wire:poll.60s
    @endif
>

    {{--
        Lade-Overlay während der Installation: fragt alle 3 s den Zustand ab.
        Ist die Kasse nicht erreichbar (Wartungsmodus, Dienste starten neu),
        wird gewartet; sobald sie wieder antwortet und nichts mehr läuft,
        lädt die Seite neu und zeigt das Ergebnis.
    --}}
    <div
        wire:ignore
        x-data="{
            active: false,
            running: false,
            phase: 'waiting',
            startedAt: 0,
            idleSince: 0,
            url: @js(route('admin.updates.status')),
            start() {
                if (this.running) return;
                this.active = true;
                this.running = true;
                this.startedAt = Date.now();
                this.tick();
            },
            async tick() {
                let data = null;
                try {
                    const response = await fetch(this.url, {
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                        credentials: 'same-origin',
                    });
                    const json = (response.headers.get('content-type') || '').includes('application/json');
                    if (response.ok && json) {
                        data = await response.json();
                    } else if (response.ok || response.redirected || response.status === 401 || response.status === 419) {
                        // Erreichbar, aber z. B. Anmeldung abgelaufen: neu laden.
                        return this.reload();
                    }
                } catch (e) {
                    // Netzwerkfehler: Server startet gerade neu.
                }

                /*
                 * Fertig ist es erst, wenn nichts mehr läuft UND ein Ergebnis
                 * vorliegt (installiert, fehlgeschlagen, aktuell). Steht noch
                 * 'update_available' da, ist das die Lücke zwischen Prüfung und
                 * Installation – neu laden würde mitten in den Wartungsmodus
                 * führen. Hält dieser Zustand 45 s an, ist der Lauf hängen
                 * geblieben: dann doch neu laden.
                 */
                if (data === null) {
                    this.phase = 'down';
                    this.idleSince = 0;
                } else if (! data.busy && data.result !== 'update_available') {
                    return this.reload();
                } else if (! data.busy) {
                    this.idleSince = this.idleSince || Date.now();
                    if (Date.now() - this.idleSince > 45 * 1000) return this.reload();
                } else {
                    this.idleSince = 0;
                    this.phase = data.state === 'installing' ? 'installing' : 'waiting';
                }

                // Sicherheitsnetz: nach 35 Minuten auf jeden Fall neu laden.
                if (Date.now() - this.startedAt > 35 * 60 * 1000) return this.reload();
                setTimeout(() => this.tick(), 3000);
            },
            reload() {
                this.phase = 'back';
                location.reload();
            },
        }"
        x-init="@js($installing) && start()"
        x-on:update-install-started.window="start()"
        x-show="active"
        @unless($installing) style="display: none" @endunless
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
        role="alertdialog"
        aria-live="polite"
        aria-label="Update wird installiert"
        data-update-overlay
    >
        <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-center shadow-xl">
            <div class="mx-auto mb-5 h-12 w-12 animate-spin rounded-full border-4 border-line border-t-accent"></div>

            <p class="font-display text-lg font-semibold">
                <span x-show="phase === 'waiting'">Update wird gestartet …</span>
                <span x-show="phase === 'installing'" style="display: none">Update wird installiert …</span>
                <span x-show="phase === 'down'" style="display: none">Kasse startet neu …</span>
                <span x-show="phase === 'back'" style="display: none">Wieder erreichbar – lade neu …</span>
            </p>
            <p class="mt-2 text-sm text-dim">
                Das dauert meist ein bis zwei Minuten. Die Seite lädt automatisch neu,
                sobald die Kasse wieder erreichbar ist – bitte nicht schließen.
            </p>
        </div>
    </div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Software-Updates</h1>
        <p class="mt-1 text-sm text-dim">
            Neue WolfCash-Versionen werden von GitHub geladen. Die Prüfung läuft jede Nacht um 03:00 Uhr.
        </p>
    </div>

    @error('update')
        <div class="mb-4 rounded-xl border border-occupied/40 bg-occupied-soft px-4 py-3 text-sm text-occupied">
            {{ $message }}
        </div>
    @enderror

    @unless($available)
        <div class="mb-5 rounded-xl border border-line bg-surface-2 px-4 py-3 text-sm text-dim">
            Die Update-Funktion ist auf diesem Server nicht eingerichtet. Sie wird vom
            Installationsskript <code class="text-fg">deploy/install.sh</code> angelegt.
            Die Einstellungen unten werden trotzdem gespeichert.
        </div>
    @endunless

    {{-- Status --}}
    <section class="mb-5 rounded-2xl border border-line bg-surface p-5">

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="font-display text-lg font-semibold">Status</h2>

                <p class="mt-2 text-sm font-medium">
                    @if($pendingRequest)
                        <span class="text-accent">
                            {{ $pendingRequest['action'] === UpdateManager::ACTION_INSTALL ? 'Installation' : 'Prüfung' }}
                            angefordert – wird gleich gestartet …
                        </span>
                    @elseif($state === UpdateManager::STATE_CHECKING)
                        <span class="text-accent">Suche nach Updates …</span>
                    @elseif($state === UpdateManager::STATE_INSTALLING)
                        <span class="text-accent">Update wird installiert … Die Kasse ist dabei kurz nicht erreichbar.</span>
                    @elseif($result === UpdateManager::RESULT_UPDATE_AVAILABLE)
                        <span class="text-accent">Neue Version verfügbar: {{ $status['latest_version'] }}</span>
                    @elseif($result === UpdateManager::RESULT_INSTALLED)
                        <span class="text-free">{{ $installed }} installiert</span>
                    @elseif($result === UpdateManager::RESULT_UP_TO_DATE)
                        <span class="text-free">WolfCash ist aktuell</span>
                    @elseif($result === UpdateManager::RESULT_FAILED)
                        <span class="text-occupied">Letzter Lauf fehlgeschlagen</span>
                    @else
                        <span class="text-dim">Noch nicht geprüft</span>
                    @endif
                </p>

                @if($status['message'] && $result === UpdateManager::RESULT_FAILED)
                    <p class="mt-1 text-sm text-occupied">{{ $status['message'] }}</p>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    wire:click="checkNow"
                    wire:loading.attr="disabled"
                    @disabled(! $available || $busy)
                    class="rounded-full border border-line px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Jetzt prüfen
                </button>

                @if($result === UpdateManager::RESULT_UPDATE_AVAILABLE)
                    <button
                        type="button"
                        wire:click="installNow"
                        wire:confirm="{{ $status['latest_version'] }} jetzt installieren? Die Kasse ist dabei ein bis zwei Minuten nicht erreichbar."
                        wire:loading.attr="disabled"
                        @disabled(! $available || $busy)
                        class="rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ $status['latest_version'] }} installieren
                    </button>
                @endif
            </div>
        </div>

        <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="text-xs text-dim">Installierte Version</dt>
                <dd class="mt-1 text-base font-semibold">{{ $installed }}</dd>
                @if($ahead > 0 || $status['branch'])
                    <dd class="text-xs text-dim">
                        @if($ahead > 0)
                            + {{ $ahead }} {{ $ahead === 1 ? 'Änderung' : 'Änderungen' }} danach
                        @endif
                        @if($status['branch'])
                            (Branch {{ $status['branch'] }})
                        @endif
                    </dd>
                @endif
                @if($formatDate($status['current']['date'] ?? null))
                    <dd class="text-xs text-dim">Stand {{ $formatDate($status['current']['date'] ?? null) }}</dd>
                @endif
            </div>

            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="text-xs text-dim">Neueste Version</dt>
                <dd class="mt-1 text-base font-semibold">{{ $status['latest_version'] ?? '–' }}</dd>
                @if($formatDate($status['remote']['date'] ?? null))
                    <dd class="text-xs text-dim">vom {{ $formatDate($status['remote']['date'] ?? null) }}</dd>
                @endif
            </div>

            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="text-xs text-dim">Zuletzt geprüft</dt>
                <dd class="mt-1">{{ $status['checked_at']?->format('d.m.Y H:i') ?? '–' }}</dd>
            </div>

            <div class="rounded-xl bg-surface-2 p-3">
                <dt class="text-xs text-dim">Zuletzt installiert</dt>
                <dd class="mt-1">{{ $status['installed_at']?->format('d.m.Y H:i') ?? '–' }}</dd>
            </div>
        </dl>

        @if($result === UpdateManager::RESULT_UPDATE_AVAILABLE && $status['versions'] !== [])
            <div class="mt-5">
                <h3 class="text-sm font-semibold">
                    {{ count($status['versions']) === 1 ? 'Neue Version' : count($status['versions']).' neue Versionen' }}
                </h3>
                <ul class="mt-2 divide-y divide-line rounded-xl border border-line text-sm">
                    @foreach(array_reverse($status['versions']) as $release)
                        <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-3 py-2">
                            <span class="font-semibold">{{ $release['version'] }}</span>
                            @if($formatDate($release['date']))
                                <span class="text-xs text-dim">{{ $formatDate($release['date']) }}</span>
                            @endif
                            @if($release['subject'])
                                <span class="basis-full text-dim">{{ $release['subject'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            @if($status['pending_commits'] !== [])
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-dim">Einzelne Änderungen ({{ count($status['pending_commits']) }})</summary>
                    <ul class="mt-2 divide-y divide-line rounded-xl border border-line">
                        @foreach($status['pending_commits'] as $commit)
                            <li class="flex gap-3 px-3 py-2">
                                <span class="font-mono text-xs text-dim">{{ substr($commit['sha'], 0, 7) }}</span>
                                <span>{{ $commit['subject'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endif
    </section>

    {{-- Einstellungen --}}
    <section class="mb-5 space-y-3 rounded-2xl border border-line bg-surface p-5">

        <h2 class="font-display text-lg font-semibold">Automatik</h2>

        <div class="flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4">
            <div>
                <p class="font-medium">Nach Updates suchen</p>
                <p class="mt-1 text-sm text-dim">
                    Prüft jede Nacht um 03:00 Uhr, ob auf GitHub eine neue Version bereitliegt.
                </p>
            </div>

            <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                <input type="checkbox" wire:model.live="checkEnabled" class="peer sr-only">
                <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
            </label>
        </div>

        <div @class([
            'flex items-start justify-between gap-5 rounded-xl bg-surface-2 p-4',
            'opacity-50' => ! $checkEnabled,
        ])>
            <div>
                <p class="font-medium">Updates automatisch installieren</p>
                <p class="mt-1 text-sm text-dim">
                    Installiert eine gefundene Version direkt nach der nächtlichen Prüfung.
                    Die Kasse ist dabei ein bis zwei Minuten nicht erreichbar – nur aktivieren,
                    wenn um 03:00 Uhr nicht kassiert wird.
                </p>
            </div>

            <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                <input type="checkbox" wire:model.live="autoInstall" @disabled(! $checkEnabled) class="peer sr-only">
                <span class="h-7 w-12 rounded-full bg-line transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40"></span>
                <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
            </label>
        </div>
    </section>

    @if($log !== '')
        <details class="rounded-2xl border border-line bg-surface p-5" @if($busy) open @endif>
            <summary class="cursor-pointer text-sm font-semibold">Protokoll des letzten Laufs</summary>
            <pre class="mt-3 max-h-80 overflow-auto whitespace-pre-wrap rounded-xl bg-ink p-3 font-mono text-xs text-dim">{{ $log }}</pre>
        </details>
    @endif
</div>
