<div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Geräteverwaltung</h1>
        <p class="mt-1 text-sm text-dim">Kassen-Terminals freigeben, sperren oder löschen.</p>
    </div>

    @if(config('demo.enabled'))
        <div class="mb-6 rounded-2xl border border-occupied/40 bg-occupied-soft p-4 text-sm">
            <p class="font-semibold text-occupied">Demo-Modus aktiv</p>
            <p class="mt-1">
                Neue Geräte werden automatisch freigegeben, der QR-Code ist öffentlich unter
                <a href="{{ route('demo') }}" class="font-mono underline">/demo</a> erreichbar.
                Nur auf einem Demo-System ohne echte Daten verwenden (<code class="font-mono">WOLFCASH_DEMO_MODE</code> in der .env).
            </p>
        </div>
    @endif

    <section class="mb-6 flex flex-col gap-5 rounded-2xl border border-line p-5 sm:flex-row sm:items-center">
        @if($setupLink)
            <div class="shrink-0 self-start rounded-xl bg-white p-2">
                {!! $setupQr !!}
            </div>

            <div class="min-w-0 text-sm">
                <h2 class="font-display text-lg font-semibold tracking-tight">WolfCash-App einrichten</h2>
                <p class="mt-1 text-dim">
                    QR-Code mit der Kamera des Handys oder in der WolfCash-App scannen.
                    Die App verbindet sich dann mit diesem Kassensystem – danach das Gerät hier unten freigeben.
                </p>
                <dl class="mt-3 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1 text-xs">
                    <dt class="text-dim">Betrieb</dt>
                    <dd class="font-medium">{{ $setupLink->serverName() }}</dd>
                    <dt class="text-dim">Server</dt>
                    <dd class="break-all font-mono">{{ $setupLink->apiUrl() }}</dd>
                </dl>
            </div>
        @else
            <div class="text-sm">
                <h2 class="font-display text-lg font-semibold tracking-tight">WolfCash-App einrichten</h2>
                <p class="mt-1 text-dim">
                    Für den Einrichtungs-QR-Code fehlt die Server-Identität.
                    @if($isAdmin)
                        Am Server <code class="font-mono">php artisan wolfcash:server-identity</code> ausführen und die Werte in die .env übernehmen.
                    @else
                        Bitte einen Gesamt-Admin fragen.
                    @endif
                </p>
            </div>
        @endif
    </section>

    @if($isAdmin)
        <x-club-single-hint />
    @elseif($paused)
        <p class="mb-4 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm text-dim">
            Dein Verein ist gerade pausiert. Neue Geräte kannst du freigeben, sobald er kassiert.
        </p>
    @endif

    @error('device')
        <p class="mb-4 rounded-lg border border-occupied/40 bg-occupied-soft px-4 py-2.5 text-sm text-occupied">{{ $message }}</p>
    @enderror

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
            <tr>
                <th class="px-4 py-3 text-left font-medium">Name</th>
                <th class="px-4 py-3 text-left font-medium">Plattform</th>
                <th class="px-4 py-3 text-left font-medium">Status</th>
                @if($clubs->isNotEmpty())
                    <th class="px-4 py-3 text-left font-medium">Kassiert für</th>
                @endif
                <th class="px-4 py-3 text-right font-medium">Aktionen</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-line">
            @forelse($devices as $device)
                <tr wire:key="device-{{ $device->id }}" class="transition hover:bg-surface-2/40">
                    <td class="px-4 py-3 font-medium">
                        @if($editingId === $device->id)
                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    wire:model="name"
                                    wire:keydown.enter="saveName"
                                    autofocus
                                    class="w-40 rounded-lg border border-line bg-surface-2 px-2.5 py-1.5 text-sm focus:border-accent focus:outline-none"
                                >
                                <button
                                    wire:click="saveName"
                                    class="rounded-full border border-free/40 px-2.5 py-1 text-xs font-medium text-free transition hover:bg-free/10"
                                >
                                    Speichern
                                </button>
                                <button
                                    wire:click="cancelEditing"
                                    class="rounded-full border border-line px-2.5 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                                >
                                    Abbrechen
                                </button>
                            </div>
                            @error('name')
                                <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                            @enderror
                        @else
                            <div class="flex items-center gap-2">
                                {{ $device->name }}

                                {{-- Code wie auf der Freigabe-Seite des Geräts angezeigt --}}
                                <span
                                    class="rounded-full bg-surface-2 px-2 py-0.5 font-mono text-xs text-dim"
                                    title="Geräte-Code"
                                >
                                    {{ strtoupper(substr($device->fingerprint, 0, 4)) }}
                                </span>

                                <button
                                    wire:click="startEditing({{ $device->id }})"
                                    class="text-xs font-medium text-dim underline decoration-dotted transition hover:text-accent"
                                >
                                    Umbenennen
                                </button>
                            </div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-dim">{{ $device->platform }}</td>
                    <td class="px-4 py-3">
                        @php
                            $badge = match($device->status) {
                                \App\Enums\DeviceStatus::Approved => ['bg-free/15 text-free', 'Freigegeben'],
                                \App\Enums\DeviceStatus::Blocked => ['bg-occupied/15 text-occupied', 'Gesperrt'],
                                default => ['bg-accent/15 text-accent', 'Wartet'],
                            };
                        @endphp
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge[0] }}">
                                {{ $badge[1] }}
                            </span>
                        @if($device->delete_protected)
                            <span class="ml-1 whitespace-nowrap rounded-full bg-surface-2 px-2.5 py-0.5 text-xs font-medium text-dim" title="Kann nicht gelöscht werden, auch nicht beim Zurücksetzen">Löschsperre</span>
                        @endif
                        @if($device->training_mode)
                            <a href="{{ route('admin.training') }}" wire:navigate class="ml-1 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs font-medium text-amber-500">Training</a>
                        @endif
                    </td>
                    @if($clubs->isNotEmpty())
                        <td class="px-4 py-3">
                            <select
                                wire:change="assignClub({{ $device->id }}, $event.target.value)"
                                aria-label="Verein von {{ $device->name }}"
                                class="rounded-lg border border-line bg-surface-2 px-2.5 py-1.5 text-sm focus:border-accent focus:outline-none"
                            >
                                @foreach($clubs as $club)
                                    <option value="{{ $club->is_default ? '' : $club->id }}" @selected(\App\Models\Club::resolveId($device->club_id) === $club->id)>{{ $club->name }}</option>
                                @endforeach
                            </select>
                        </td>
                    @endif
                    <td class="px-4 py-3 text-right">
                        <div class="flex justify-end gap-2">
                            @if($device->status !== \App\Enums\DeviceStatus::Approved && ! $paused)
                                <button
                                    wire:click="approve({{ $device->id }})"
                                    class="rounded-full border border-free/40 px-3 py-1 text-xs font-medium text-free transition hover:bg-free/10"
                                >
                                    Freigeben
                                </button>
                            @endif

                            @if($device->status !== \App\Enums\DeviceStatus::Blocked)
                                <button
                                    wire:click="block({{ $device->id }})"
                                    class="rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                                >
                                    Sperren
                                </button>
                            @endif

                            @if($isAdmin)
                                <button
                                    wire:click="toggleProtection({{ $device->id }})"
                                    class="whitespace-nowrap rounded-full border border-line px-3 py-1 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                                >
                                    {{ $device->delete_protected ? 'Löschsperre aufheben' : 'Löschsperre setzen' }}
                                </button>
                            @endif

                            @unless($device->delete_protected)
                                <button
                                    wire:click="delete({{ $device->id }})"
                                    wire:confirm="Gerät „{{ $device->name }}“ löschen? Es kann sofort nicht mehr kassieren und muss sich {{ in_array($device->platform, ['kiosk', 'kds'], true) ? 'neu einrichten lassen (Installationsskript am Gerät)' : 'neu anmelden und freigegeben werden' }}. Bisherige Umsätze bleiben erhalten."
                                    class="rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                                >
                                    Löschen
                                </button>
                            @endunless
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $clubs->isNotEmpty() ? 5 : 4 }}" class="px-4 py-8 text-center text-dim">Keine Geräte registriert.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

</div>
