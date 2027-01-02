@php
    $eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €';

    $bytes = function (?int $value): string {
        if ($value === null) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = $value > 0 ? min(count($units) - 1, (int) floor(log($value, 1024))) : 0;

        return number_format($value / (1024 ** $power), $power >= 3 ? 1 : 0, ',', '.').' '.$units[$power];
    };

    $duration = function (?int $seconds): string {
        if ($seconds === null) {
            return '—';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $days > 0
            ? "{$days} T {$hours} Std"
            : ($hours > 0 ? "{$hours} Std {$minutes} Min" : "{$minutes} Min");
    };

    /*
     * Schwellwerte für die Auslastungsbalken: Farbe immer zusammen
     * mit einem Text-Status, nie Farbe allein.
     */
    $level = fn (?float $percent) => match (true) {
        $percent === null => ['label' => 'n. v.', 'bar' => 'bg-line', 'text' => 'text-dim'],
        $percent >= 90 => ['label' => 'Kritisch', 'bar' => 'bg-occupied', 'text' => 'text-occupied'],
        $percent >= 70 => ['label' => 'Erhöht', 'bar' => 'bg-accent', 'text' => 'text-accent'],
        default => ['label' => 'Normal', 'bar' => 'bg-free', 'text' => 'text-free'],
    };

    $hourMax = max(1, collect($hourlyRevenue)->max('value'));
    $weekMax = max(1, collect($weeklyRevenue)->max('value'));
    $methodsTotal = max(1, collect($paymentMethods)->where('is_voucher', false)->sum('total'));
    $productMax = max(1, collect($topProducts)->max('quantity'));

    $closing = $operations['daily_closing_today'];
@endphp

<div wire:poll.30s>

    {{-- Kopf --}}
    <div class="mb-6 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Übersicht</h1>
            <p class="mt-1 text-sm text-dim">
                {{ now()->locale('de')->translatedFormat('l, d. F Y') }}
                · aktualisiert {{ $updatedAt->format('H:i:s') }}
            </p>
            @if($dashboardClub = auth()->user()?->restrictedClub())
                <p class="mt-1 text-sm">
                    Umsätze für <span class="font-medium">{{ $dashboardClub->name }}</span> (vom Verein kassiert).
                </p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()?->isAnyAdmin())
                <button type="button" wire:click="$dispatch('setup-open')" class="rounded-xl border border-line px-3 py-2 text-sm font-medium text-dim transition hover:border-accent hover:text-accent">
                    Einrichtung
                </button>
            @endif
            <a href="{{ route('admin.daily-summary') }}" class="rounded-xl border border-line px-3 py-2 text-sm font-medium text-dim transition hover:border-accent hover:text-accent">
                Tagesübersicht
            </a>
            <a href="{{ route('pos.index') }}" class="rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
                Kasse öffnen
            </a>
        </div>
    </div>

    @if(auth()->user()?->isAnyAdmin())
        <livewire:admin.setup.wizard wire:key="setup-wizard" />
    @endif

    {{-- Kennzahlen --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

        <div class="col-span-2 rounded-2xl border border-line bg-surface p-5 lg:col-span-1">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Umsatz heute</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums">{{ $eur($kpis['revenue_today']) }}</p>
            <p class="mt-1 text-sm text-dim">
                @if($kpis['revenue_trend'] !== null)
                    <span class="font-medium {{ $kpis['revenue_trend'] >= 0 ? 'text-free' : 'text-occupied' }}">
                        {{ $kpis['revenue_trend'] >= 0 ? '▲' : '▼' }} {{ abs($kpis['revenue_trend']) }} %
                    </span>
                    ggü. gestern bis {{ now()->format('H:i') }}
                @else
                    Gestern bis {{ now()->format('H:i') }}: {{ $eur($kpis['revenue_yesterday_same_time']) }}
                @endif
            </p>
        </div>

        <div class="rounded-2xl border border-line bg-surface p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Zahlungen</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums">{{ $kpis['payments_today'] }}</p>
            <p class="mt-1 text-sm text-dim">Ø Bon {{ $eur($kpis['average_receipt']) }}</p>
        </div>

        <a href="{{ route('admin.orders') }}" class="rounded-2xl border border-line bg-surface p-5 transition hover:border-accent">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Offen</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums {{ $kpis['open_amount'] > 0 ? 'text-accent' : '' }}">
                {{ $eur($kpis['open_amount']) }}
            </p>
            <p class="mt-1 text-sm text-dim">{{ $kpis['orders_open'] }} offene {{ $kpis['orders_open'] === 1 ? 'Bestellung' : 'Bestellungen' }}</p>
        </a>

        <a href="{{ auth()->user()?->isAdmin() ? route('admin.tables') : '#' }}" class="rounded-2xl border border-line bg-surface p-5 transition hover:border-accent">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Tische belegt</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums">
                {{ $kpis['tables_occupied'] }}<span class="text-lg text-dim"> / {{ $kpis['tables_total'] }}</span>
            </p>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2">
                <div class="h-full rounded-full bg-accent" style="width: {{ $kpis['tables_total'] > 0 ? round($kpis['tables_occupied'] / $kpis['tables_total'] * 100) : 0 }}%"></div>
            </div>
        </a>

        <div class="rounded-2xl border border-line bg-surface p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Bestellungen heute</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums">{{ $kpis['orders_today'] }}</p>
        </div>

        <a href="{{ route('admin.cancellations') }}" class="rounded-2xl border border-line bg-surface p-5 transition hover:border-accent">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Stornos heute</p>
            <p class="mt-2 font-display text-3xl font-semibold tabular-nums {{ $kpis['cancellations_count'] > 0 ? 'text-occupied' : '' }}">
                {{ $kpis['cancellations_count'] }}
            </p>
            <p class="mt-1 text-sm text-dim">{{ $eur($kpis['cancellations_amount']) }}</p>
        </a>

        <a href="{{ route('admin.daily-summary') }}" class="col-span-2 rounded-2xl border p-5 transition hover:border-accent {{ $closing ? 'border-free/40 bg-free-soft' : 'border-line bg-surface' }}">
            <p class="text-xs font-semibold uppercase tracking-wide text-dim">Tagesabschluss</p>
            @if($closing)
                <p class="mt-2 font-display text-xl font-semibold text-free">✓ Abgeschlossen um {{ $closing->closed_at->format('H:i') }}</p>
                <p class="mt-1 text-sm text-dim">{{ $eur($operations['daily_closing_paid']) }} abgerechnet</p>
            @else
                <p class="mt-2 font-display text-xl font-semibold">Noch offen</p>
                <p class="mt-1 text-sm text-dim">
                    Letzter Abschluss:
                    {{ $operations['last_closing']?->business_date->format('d.m.Y') ?? 'noch keiner' }}
                </p>
            @endif
        </a>

    </div>

    {{-- Umsatzverlauf --}}
    <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-3">

        <section class="rounded-2xl border border-line bg-surface p-5 lg:col-span-2">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="font-display text-lg font-semibold">Umsatz nach Stunde</h2>
                <span class="text-xs text-dim">heute</span>
            </div>

            <div class="flex h-44 items-end gap-1 border-b border-line">
                @foreach($hourlyRevenue as $hour)
                    <div class="group relative flex h-full flex-1 items-end">
                        <div
                            class="w-full rounded-t {{ $hour['current'] ? 'bg-accent' : 'bg-accent/45 group-hover:bg-accent/70' }}"
                            style="height: {{ $hour['value'] > 0 ? max(2, round($hour['value'] / $hourMax * 100)) : 0 }}%"
                        ></div>
                        <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg border border-line bg-surface-2 px-2 py-1 text-xs shadow-lg group-hover:block">
                            <span class="text-dim">{{ $hour['label'] }}–{{ sprintf('%02d', (int) $hour['label'] + 1) }} Uhr</span>
                            <span class="ml-1 font-semibold tabular-nums">{{ $eur($hour['value']) }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-1.5 flex gap-1 text-[10px] tabular-nums text-dim">
                @foreach($hourlyRevenue as $hour)
                    <span class="flex-1 text-center {{ $hour['current'] ? 'font-semibold text-fg' : '' }}">
                        {{ ($loop->index % 2 === 0 || $loop->last) ? $hour['label'] : '' }}
                    </span>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-line bg-surface p-5">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="font-display text-lg font-semibold">Letzte 7 Tage</h2>
                <span class="text-xs tabular-nums text-dim">Σ {{ $eur(collect($weeklyRevenue)->sum('value')) }}</span>
            </div>

            <div class="flex h-44 items-end gap-2 border-b border-line">
                @foreach($weeklyRevenue as $day)
                    <div class="group relative flex h-full flex-1 items-end">
                        <div
                            class="w-full rounded-t {{ $day['current'] ? 'bg-accent' : 'bg-accent/45 group-hover:bg-accent/70' }}"
                            style="height: {{ $day['value'] > 0 ? max(2, round($day['value'] / $weekMax * 100)) : 0 }}%"
                        ></div>
                        <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg border border-line bg-surface-2 px-2 py-1 text-xs shadow-lg group-hover:block">
                            <span class="text-dim">{{ $day['label'] }} {{ $day['date'] }}</span>
                            <span class="ml-1 font-semibold tabular-nums">{{ $eur($day['value']) }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-1.5 flex gap-2 text-[10px] text-dim">
                @foreach($weeklyRevenue as $day)
                    <span class="flex-1 text-center {{ $day['current'] ? 'font-semibold text-fg' : '' }}">{{ $day['label'] }}</span>
                @endforeach
            </div>
        </section>

    </div>

    {{-- Zahlungsarten, Top-Produkte, Betrieb --}}
    <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-3">

        <section class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-display text-lg font-semibold">Zahlungsarten</h2>

            @forelse($paymentMethods as $method)
                <div class="mb-3 last:mb-0">
                    <div class="flex items-baseline justify-between text-sm">
                        <span class="font-medium">
                            {{ $method['label'] }}
                            <span class="text-xs font-normal text-dim">· {{ $method['count'] }}×</span>
                        </span>
                        <span class="tabular-nums">{{ $eur($method['total']) }}</span>
                    </div>
                    @unless($method['is_voucher'])
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-2">
                            <div class="h-full rounded-full bg-accent" style="width: {{ round($method['total'] / $methodsTotal * 100) }}%"></div>
                        </div>
                    @else
                        <p class="mt-0.5 text-xs text-dim">nicht im Umsatz enthalten</p>
                    @endunless
                </div>
            @empty
                <p class="text-sm text-dim">Heute noch keine Zahlungen.</p>
            @endforelse
        </section>

        <section class="rounded-2xl border border-line bg-surface p-5">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="font-display text-lg font-semibold">Top-Produkte</h2>
                <a href="{{ route('admin.product-reports') }}" class="text-xs text-dim hover:text-accent">Statistik →</a>
            </div>

            @forelse($topProducts as $product)
                <div class="mb-3 last:mb-0">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="truncate font-medium">{{ $product['name'] }}</span>
                        <span class="shrink-0 tabular-nums">
                            {{ $product['quantity'] }}×
                            <span class="text-xs text-dim">· {{ $eur($product['revenue']) }}</span>
                        </span>
                    </div>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-2">
                        <div class="h-full rounded-full bg-accent" style="width: {{ round($product['quantity'] / $productMax * 100) }}%"></div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-dim">Heute noch nichts verkauft.</p>
            @endforelse
        </section>

        <section class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-display text-lg font-semibold">Betrieb</h2>

            <dl class="divide-y divide-line text-sm">
                <a href="{{ auth()->user()?->isAnyAdmin() ? route('admin.devices') : '#' }}" class="flex items-center justify-between py-2.5 first:pt-0 hover:text-accent">
                    <dt class="text-dim">Geräte online</dt>
                    <dd class="tabular-nums font-medium">
                        {{ $operations['devices_online'] }} / {{ $operations['devices_approved'] }}
                    </dd>
                </a>

                @if($operations['devices_pending'] > 0)
                    <a href="{{ auth()->user()?->isAnyAdmin() ? route('admin.devices') : '#' }}" class="flex items-center justify-between py-2.5 hover:text-accent">
                        <dt class="text-dim">Warten auf Freigabe</dt>
                        <dd class="rounded-full bg-accent/15 px-2 py-0.5 text-xs font-semibold text-accent">
                            {{ $operations['devices_pending'] }} {{ $operations['devices_pending'] === 1 ? 'Gerät' : 'Geräte' }}
                        </dd>
                    </a>
                @endif

                @if($missingTaxRates > 0)
                    <a href="{{ route('admin.product-categories') }}" class="block py-2.5 hover:text-accent">
                        <div class="flex items-center justify-between">
                            <dt class="text-occupied">Steuersätze fehlen</dt>
                            <dd class="rounded-full bg-accent/15 px-2 py-0.5 text-xs font-semibold text-accent">
                                ! {{ $missingTaxRates }} {{ $missingTaxRates === 1 ? 'Kategorie' : 'Kategorien' }}
                            </dd>
                        </div>
                        <p class="mt-1 text-xs text-dim">Ohne Steuersatz zählen sie als 20 %. Antippen und unter Produktkategorien den richtigen Satz wählen.</p>
                    </a>
                @endif

                @foreach($rksvAttention as $note)
                    <a href="{{ route('admin.rksv') }}" class="block py-2.5 hover:text-accent">
                        <div class="flex items-center justify-between">
                            <dt @class(['text-occupied' => $note['danger']])>{{ $note['title'] }}</dt>
                            <dd class="rounded-full bg-accent/15 px-2 py-0.5 text-xs font-semibold text-accent">{{ $note['badge'] }}</dd>
                        </div>
                        <p class="mt-1 text-xs text-dim">{{ $note['text'] }}</p>
                    </a>
                @endforeach

                @foreach($operations['card_payments_attention'] as $cardPayment)
                    <div class="py-2.5">
                        <div class="flex items-center justify-between">
                            <dt class="text-occupied">Kartenzahlung prüfen</dt>
                            <dd class="rounded-full bg-occupied-soft px-2 py-0.5 text-xs font-semibold tabular-nums text-occupied">
                                ⚠ {{ number_format((float) $cardPayment->amount, 2, ',', '.') }} €
                            </dd>
                        </div>
                        <p class="mt-1 text-xs text-dim">
                            Bestellung #{{ $cardPayment->order_id }},
                            {{ $cardPayment->created_at->format('d.m. H:i') }}:
                            bei SumUp abgebucht, aber nicht verbucht
                            ({{ $cardPayment->failure_message }}).
                            Im SumUp-Dashboard prüfen
                            (<span class="font-mono">{{ $cardPayment->sumup_transaction_id ?? '–' }}</span>).
                        </p>
                    </div>
                @endforeach

                <a href="{{ route('admin.print-jobs') }}" class="flex items-center justify-between py-2.5 hover:text-accent">
                    <dt class="text-dim">Druckjobs in Warteschlange</dt>
                    <dd class="tabular-nums font-medium">{{ $operations['print_jobs_waiting'] }}</dd>
                </a>

                <a href="{{ route('admin.print-jobs') }}" class="flex items-center justify-between py-2.5 hover:text-accent">
                    <dt class="text-dim">Fehlgeschlagene Drucke heute</dt>
                    <dd class="tabular-nums font-medium">
                        @if($operations['print_jobs_failed_today'] > 0)
                            <span class="rounded-full bg-occupied-soft px-2 py-0.5 text-xs font-semibold text-occupied">
                                ⚠ {{ $operations['print_jobs_failed_today'] }}
                            </span>
                        @else
                            0
                        @endif
                    </dd>
                </a>
            </dl>
        </section>

    </div>

    {{-- Server --}}
    <section class="mt-3 rounded-2xl border border-line bg-surface p-5">
        <div class="mb-5 flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
            <h2 class="font-display text-lg font-semibold">Serverauslastung</h2>
            <p class="text-xs text-dim">
                {{ $server['hostname'] }}
                · PHP {{ $server['php_version'] }}
                · Laravel {{ $server['laravel_version'] }}
                · Uptime {{ $duration($server['uptime_seconds']) }}
            </p>
        </div>

        @php
            $meters = [
                [
                    'label' => 'CPU',
                    'percent' => $server['cpu']['percent'] ?? null,
                    'detail' => $server['cpu']
                        ? 'Load '.number_format($server['cpu']['load_1'], 2, ',', '').' / '.number_format($server['cpu']['load_5'], 2, ',', '').' / '.number_format($server['cpu']['load_15'], 2, ',', '').' · '.$server['cpu']['cores'].' Kerne'
                        : 'nur auf Linux verfügbar',
                ],
                [
                    'label' => 'Arbeitsspeicher',
                    'percent' => $server['memory']['percent'] ?? null,
                    'detail' => $server['memory']
                        ? $bytes($server['memory']['used']).' von '.$bytes($server['memory']['total'])
                        : 'nur auf Linux verfügbar',
                ],
                [
                    'label' => 'Speicherplatz',
                    'percent' => $server['disk']['percent'] ?? null,
                    'detail' => $server['disk']
                        ? $bytes($server['disk']['used']).' von '.$bytes($server['disk']['total'])
                        : 'nicht verfügbar',
                ],
            ];
        @endphp

        <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
            @foreach($meters as $meter)
                @php $state = $level($meter['percent']); @endphp
                <div>
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm font-medium">{{ $meter['label'] }}</span>
                        <span class="text-xs font-semibold {{ $state['text'] }}">{{ $state['label'] }}</span>
                    </div>
                    <p class="mt-1 font-display text-2xl font-semibold tabular-nums">
                        {{ $meter['percent'] !== null ? $meter['percent'].' %' : '—' }}
                    </p>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-surface-2">
                        <div class="h-full rounded-full {{ $state['bar'] }}" style="width: {{ $meter['percent'] ?? 0 }}%"></div>
                    </div>
                    <p class="mt-1.5 text-xs tabular-nums text-dim">{{ $meter['detail'] }}</p>
                </div>
            @endforeach
        </div>

        {{-- Dienste --}}
        @php
            $queuePending = $server['queue']['pending'];
            $queueFailed = $server['queue']['failed'];
            $queueStuck = ($server['queue']['oldest_seconds'] ?? 0) > 120;

            $services = [
                [
                    'label' => 'Datenbank',
                    'ok' => $server['database']['ok'],
                    'value' => $server['database']['ok']
                        ? number_format($server['database']['latency_ms'], 1, ',', '').' ms'
                        : 'nicht erreichbar',
                    'detail' => strtoupper($server['database']['driver']).($server['database']['size'] ? ' · '.$bytes($server['database']['size']) : ''),
                ],
                [
                    'label' => 'Warteschlange',
                    'ok' => ! $queueStuck,
                    'value' => $queuePending === null ? $server['queue']['driver'] : $queuePending.' Jobs',
                    'detail' => $queueStuck
                        ? 'ältester Job seit '.$duration($server['queue']['oldest_seconds'])
                        : 'Worker arbeitet ab',
                ],
                [
                    'label' => 'Fehlgeschlagene Jobs',
                    'ok' => ! $queueFailed,
                    'value' => $queueFailed ?? '—',
                    'detail' => $queueFailed
                        ? (auth()->user()?->isAdmin() ? 'Antippen für Details' : 'Admin informieren')
                        : 'keine',
                    // Admins öffnen die Liste (anzeigen, erneut versuchen, löschen).
                    'href' => $queueFailed && auth()->user()?->isAdmin() ? route('admin.failed-jobs') : null,
                ],
                [
                    'label' => 'Live-Updates (Reverb)',
                    'ok' => $server['reverb']['ok'] ?? null,
                    'value' => $server['reverb'] === null ? 'deaktiviert' : ($server['reverb']['ok'] ? 'verbunden' : 'nicht erreichbar'),
                    'detail' => $server['reverb'] ? $server['reverb']['host'].':'.$server['reverb']['port'] : '',
                ],
            ];

            $isAdmin = (bool) auth()->user()?->isAdmin();
            $ago = fn (int $seconds): string => $seconds < 60 ? 'gerade eben' : 'vor '.$duration($seconds);

            // Zeitplaner (schedule:run) – ohne ihn kein Druck-Fallback, SumUp-Abgleich, Backup
            $schedulerAge = $server['scheduler']['age_seconds'];
            $services[] = [
                'label' => 'Zeitplaner',
                'ok' => $schedulerAge !== null && $schedulerAge <= \App\Services\ServerMetrics::SCHEDULER_MAX_AGE,
                'warn' => $schedulerAge === null,
                'value' => $schedulerAge === null ? 'keine Rückmeldung' : ($schedulerAge <= \App\Services\ServerMetrics::SCHEDULER_MAX_AGE ? 'läuft' : 'steht'),
                'detail' => $schedulerAge === null
                    ? 'noch kein Lebenszeichen'
                    : ($schedulerAge <= \App\Services\ServerMetrics::SCHEDULER_MAX_AGE ? 'zuletzt '.$ago($schedulerAge) : 'seit '.$duration($schedulerAge).' – Druck-Fallback, SumUp-Abgleich und Sicherung laufen nicht'),
            ];

            // Queue-Worker – arbeitet Druckjobs und Live-Updates ab (bei "sync" gibt es keinen)
            $workerAge = $server['worker']['age_seconds'];
            if ($server['queue']['driver'] !== 'sync') {
                $services[] = [
                    'label' => 'Queue-Worker',
                    'ok' => $workerAge !== null && $workerAge <= \App\Services\ServerMetrics::WORKER_MAX_AGE,
                    'warn' => $workerAge === null,
                    'value' => $workerAge === null ? 'keine Rückmeldung' : ($workerAge <= \App\Services\ServerMetrics::WORKER_MAX_AGE ? 'läuft' : 'steht'),
                    'detail' => $workerAge === null
                        ? 'noch kein Lebenszeichen'
                        : ($workerAge <= \App\Services\ServerMetrics::WORKER_MAX_AGE ? 'zuletzt '.$ago($workerAge) : 'seit '.$duration($workerAge).' – Druckjobs bleiben liegen'),
                ];
            }

            if ($server['printers']) {
                $printers = $server['printers'];
                $services[] = [
                    'label' => 'Drucker',
                    'ok' => $printers['offline'] === [],
                    'value' => $printers['reachable'].'/'.$printers['total'].' erreichbar',
                    'detail' => $printers['offline'] === [] ? 'alle aktiven Drucker' : 'nicht erreichbar: '.implode(', ', $printers['offline']),
                    'href' => $isAdmin ? route('admin.printers') : null,
                ];
            }

            if ($server['backup']) {
                $backup = $server['backup'];
                $backupAt = $backup['last_success_at'];
                $backupFailed = $backup['last_error'] && (! $backupAt || $backup['last_error_at']?->gt($backupAt));
                $backupOld = ! $backupAt || $backupAt->lt(now()->subHours(\App\Services\ServerMetrics::BACKUP_MAX_AGE_HOURS));
                $services[] = [
                    'label' => 'Datensicherung',
                    'ok' => ! $backupFailed && ! $backupOld,
                    'warn' => ! $backupFailed && $backupOld,
                    'value' => $backupFailed ? 'fehlgeschlagen' : ($backupAt ? $backupAt->diffForHumans() : 'noch keine'),
                    'detail' => $backupFailed
                        ? \Illuminate\Support\Str::limit($backup['last_error'], 80)
                        : ($backupAt ? $backupAt->format('d.m.Y H:i').' · '.$backup['count'].' gespeichert' : 'läuft nachts um 04:00'),
                    'href' => $isAdmin ? route('admin.backups') : null,
                ];
            }

            if ($server['code']) {
                $stale = $server['code']['stale'];
                $services[] = [
                    'label' => 'Code-Stand',
                    'ok' => $stale === 0,
                    'value' => $stale === 0 ? 'aktuell' : 'veraltet',
                    'detail' => $stale === 0
                        ? 'PHP lädt den installierten Code'
                        : $stale.' geänderte Dateien noch nicht geladen'.($isAdmin ? ' – antippen zum Neuladen' : ' – Admin informieren'),
                    'action' => $stale > 0 && $isAdmin ? 'reloadCode' : null,
                ];
            }

            if ($server['update']) {
                $update = $server['update'];
                $services[] = [
                    'label' => 'Software',
                    'ok' => ! $update['available'],
                    'warn' => $update['available'],
                    'value' => $update['available'] ? ($update['latest'] ? 'v'.$update['latest'].' verfügbar' : 'Update verfügbar') : 'aktuell',
                    'detail' => $update['current'] ? 'installiert: v'.$update['current'] : '',
                    'href' => $isAdmin ? route('admin.updates') : null,
                ];
            }

            // Fehler im Laravel-Log (24 h)
            if ($server['log_errors'] !== null) {
                $logCount = $server['log_errors']['count'];
                $services[] = [
                    'label' => 'Log-Fehler (24 h)',
                    'ok' => $logCount === 0,
                    'warn' => $logCount > 0 && $logCount < 10,
                    'value' => $logCount === 0 ? 'keine' : $logCount.' Fehler',
                    'detail' => $logCount === 0
                        ? 'storage/logs'
                        : ($isAdmin ? 'Antippen für die letzten Meldungen' : 'Admin informieren'),
                    'action' => $logCount > 0 && $isAdmin ? 'openLogErrors' : null,
                ];
            }

            // E-Mail-Versand
            if ($server['mail'] !== null) {
                $mail = $server['mail'];
                $mailOkAt = $mail['last_success_at'];
                $mailFailed = $mail['last_error'] && (! $mailOkAt || $mail['last_error_at']?->gt($mailOkAt));
                $services[] = [
                    'label' => 'E-Mail',
                    'ok' => ! $mail['configured'] ? null : ! $mailFailed,
                    'value' => ! $mail['configured'] ? 'nicht eingerichtet' : ($mailFailed ? 'Fehler' : ($mailOkAt ? 'zuletzt '.$mailOkAt->diffForHumans() : 'eingerichtet')),
                    'detail' => $mailFailed
                        ? \Illuminate\Support\Str::limit($mail['last_error'], 80)
                        : ($mail['configured'] ? ($mailOkAt ? $mailOkAt->format('d.m.Y H:i') : 'noch nichts gesendet') : 'Einstellungen → E-Mail'),
                    'href' => $isAdmin ? route('admin.settings', ['tab' => 'email']) : null,
                ];
            }

            // Systemzeit (Abweichung gegenüber dem Internet)
            $clock = $server['clock'];
            $clockOffset = $clock['offset_seconds'];
            $clockAbs = $clockOffset === null ? null : abs($clockOffset);
            $clockDiff = $clockAbs === null ? '' : ($clockAbs < 60 ? $clockAbs.' s' : $duration($clockAbs));
            $services[] = [
                'label' => 'Systemzeit',
                'ok' => $clockAbs === null ? ($clock['ntp'] === false ? false : null) : $clockAbs < \App\Services\ServerMetrics::CLOCK_ERROR_SECONDS,
                'warn' => $clockAbs !== null && $clockAbs >= \App\Services\ServerMetrics::CLOCK_WARN_SECONDS && $clockAbs < \App\Services\ServerMetrics::CLOCK_ERROR_SECONDS,
                'value' => now()->format('H:i:s'),
                'detail' => ($clockOffset === null
                        ? 'Abgleich nicht möglich'
                        : ($clockAbs < 2 ? 'genau' : ($clockOffset > 0 ? 'geht '.$clockDiff.' vor' : 'geht '.$clockDiff.' nach')))
                    .($clock['ntp'] === false ? ' · NTP aus' : '')
                    .' · '.$clock['timezone'],
            ];

            // HTTPS-Zertifikat
            if ($server['ssl'] !== null) {
                $ssl = $server['ssl'];
                $sslDays = $ssl['days_left'];
                $services[] = [
                    'label' => 'SSL-Zertifikat',
                    'ok' => $sslDays !== null && $sslDays >= 0,
                    'warn' => $sslDays !== null && $sslDays >= 0 && $sslDays < \App\Services\ServerMetrics::SSL_WARN_DAYS,
                    'value' => $sslDays === null ? 'nicht prüfbar' : ($sslDays < 0 ? 'abgelaufen' : 'noch '.$sslDays.' '.($sslDays === 1 ? 'Tag' : 'Tage')),
                    'detail' => $ssl['valid_until']
                        ? $ssl['host'].' · bis '.$ssl['valid_until']->format('d.m.Y')
                        : $ssl['host'].($ssl['error'] ? ' · '.\Illuminate\Support\Str::limit($ssl['error'], 60) : ''),
                ];
            }
        @endphp

        <div class="mt-6 grid grid-cols-1 gap-3 border-t border-line pt-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($services as $service)
                @php
                    $tag = ! empty($service['action']) ? 'button' : (empty($service['href']) ? 'div' : 'a');
                    $linked = $tag !== 'div';
                    // Status: ok (grün), warn (gelb), Fehler (rot), unbekannt (grau)
                    $status = ! empty($service['warn']) ? 'warn' : ($service['ok'] === null ? 'unknown' : ($service['ok'] ? 'ok' : 'error'));
                @endphp
                <{{ $tag }}
                    @if($tag === 'a') href="{{ $service['href'] }}" @endif
                    @if($tag === 'button') type="button" wire:click="{{ $service['action'] }}" @endif
                    class="flex items-start gap-3 rounded-xl bg-ink-soft p-3 text-left {{ $linked ? 'transition hover:bg-surface-2' : '' }}"
                >
                    <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold
                        {{ match ($status) { 'ok' => 'bg-free/20 text-free', 'warn' => 'bg-accent/15 text-accent', 'error' => 'bg-occupied/20 text-occupied', default => 'bg-surface-2 text-dim' } }}">
                        {{ match ($status) { 'ok' => '✓', 'warn' => '!', 'error' => '!', default => '–' } }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs text-dim">{{ $service['label'] }}</p>
                        <p class="font-medium tabular-nums">{{ $service['value'] }}</p>
                        @if($service['detail'])
                            <p class="truncate text-xs text-dim">{{ $service['detail'] }}</p>
                        @endif
                    </div>
                </{{ $tag }}>
            @endforeach
        </div>
    </section>

    {{-- Letzte Log-Fehler (Admins) --}}
    @if($showLogErrors && $server['log_errors'])
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" wire:click.self="closeLogErrors">
            <div class="max-h-[85vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-line bg-surface p-5">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <p class="font-display text-lg font-semibold">Log-Fehler der letzten 24 Stunden ({{ $server['log_errors']['count'] }})</p>
                    <button type="button" wire:click="closeLogErrors" class="rounded-lg border border-line px-3 py-1 text-sm">Schließen</button>
                </div>
                <p class="mb-3 text-xs text-dim">Die neuesten {{ count($server['log_errors']['latest']) }} Meldungen aus storage/logs. Bei wiederholten Fehlern den Support mit diesen Zeilen informieren.</p>
                <div class="divide-y divide-line text-sm">
                    @foreach($server['log_errors']['latest'] as $entry)
                        <div class="py-2">
                            <p class="text-xs text-dim">{{ \Illuminate\Support\Carbon::parse($entry['at'])->format('d.m. H:i:s') }} · <span class="text-occupied">{{ $entry['level'] }}</span></p>
                            <p class="break-words font-mono text-xs">{{ $entry['message'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

</div>
