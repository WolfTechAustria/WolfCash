<div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Kartenterminals</h1>
        <p class="mt-1 text-sm text-dim">
            SumUp-Solo-Terminals koppeln und den Kassengeräten zuordnen.
            Gibt es nur ein Terminal, wird es von allen Geräten verwendet.
        </p>
    </div>

    @if($clubs->isNotEmpty())
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-surface p-4">
            <label for="card-readers-club" class="text-sm font-medium">Verein</label>
            <select
                id="card-readers-club"
                wire:model.live="clubId"
                class="rounded-lg border border-line bg-surface-2 px-2.5 py-1.5 text-sm focus:border-accent focus:outline-none"
            >
                @foreach($clubs as $option)
                    <option value="{{ $option->is_default ? '' : $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>
            <span class="text-xs text-dim">Zugangsdaten, Terminals und Tap to Pay gelten nur für diesen Verein.</span>
        </div>
    @elseif(! auth()->user()->isAdmin())
        <div class="mb-5 rounded-2xl border border-line bg-surface p-4 text-sm">
            Verein: <span class="font-medium">{{ $club->name }}</span>
        </div>
    @endif

    @unless($configured)
        <div class="mb-5 rounded-lg bg-occupied-soft px-3 py-2 text-sm text-occupied">
            SumUp ist nicht eingerichtet: Händlercode und API-Key unten unter „SumUp-Zugangsdaten“ eintragen.
        </div>
    @endunless

    {{-- Zugangsdaten --}}
    <section class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <h2 class="font-display text-lg font-semibold">SumUp-Zugangsdaten</h2>
        <p class="mt-1 text-sm text-dim">
            Werte aus dem SumUp-Dashboard (Einstellungen → Für Entwickler). Hier gespeicherte Werte haben
            Vorrang vor der <span class="font-mono">.env</span> und werden verschlüsselt abgelegt. Geheime Werte
            werden nie vollständig angezeigt; leer lassen behält den bisherigen Wert.
        </p>

        @unless($isDefaultClub)
            <p class="mt-2 text-sm text-dim">
                Für <span class="font-medium text-ink">{{ $club->name }}</span> eigenen <span class="font-medium text-ink">Händlercode</span> und <span class="font-medium text-ink">API-Key</span> eintragen – sie werden nie vom Standardverein übernommen.
                Affiliate- und OAuth-Daten gehören zur WolfCash-App und gelten automatisch auch hier, solange sie leer bleiben.
            </p>
        @endunless

        @if(session('credentialsSaved'))
            <div class="mt-3 rounded-lg border border-free/40 bg-free-soft px-3 py-2 text-sm text-free">{{ session('credentialsSaved') }}</div>
        @endif

        <form wire:submit="saveCredentials" class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach($credentialFields as $field => $meta)
                <div wire:key="credential-{{ $field }}">
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <label for="credential-{{ $field }}" class="text-sm font-medium">{{ $meta['label'] }}</label>

                        @if($meta['source'] === 'admin')
                            <span class="flex items-center gap-2 text-xs text-dim">
                                im Admin gesetzt
                                <button
                                    type="button"
                                    wire:click="resetCredential('{{ $field }}')"
                                    wire:confirm="{{ $meta['label'] }} {{ $isDefaultClub ? 'wieder aus der .env verwenden' : 'entfernen' }}?"
                                    class="underline decoration-dotted transition hover:text-accent"
                                >
                                    zurücksetzen
                                </button>
                            </span>
                        @elseif($meta['source'] === 'env')
                            <span class="text-xs text-dim">aus .env</span>
                        @elseif($meta['source'] === 'default')
                            <span class="text-xs text-dim">vom Standardverein</span>
                        @else
                            <span class="text-xs text-occupied">fehlt</span>
                        @endif
                    </div>

                    <input
                        id="credential-{{ $field }}"
                        type="{{ $meta['secret'] ? 'password' : 'text' }}"
                        wire:model="credentials.{{ $field }}"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="{{ $meta['secret'] ? ($meta['display'] !== '' ? 'Aktuell: '.$meta['display'] : 'nicht gesetzt') : '' }}"
                        @class([
                            'w-full rounded-lg border border-line bg-surface-2 px-3 py-2 font-mono text-sm focus:border-accent focus:outline-none',
                            'uppercase' => $field === 'merchant_code',
                        ])
                    >

                    @error('credentials.'.$field)
                        <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

            <div class="flex flex-col gap-2 sm:col-span-2 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-dim">
                    Beim Ändern von API-Key oder Händlercode prüft der Server die Daten direkt bei SumUp.
                    Ein anderer Händlercode trennt Tap to Pay; Terminals müssen dann neu gekoppelt werden.
                </p>
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="saveCredentials"
                    class="shrink-0 rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition active:scale-[0.98] disabled:opacity-50"
                >
                    Speichern
                </button>
            </div>
        </form>
    </section>

    {{-- Koppeln --}}
    <section class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <h2 class="font-display text-lg font-semibold">Terminal koppeln</h2>
        <p class="mt-1 text-sm text-dim">
            Am Solo abmelden, dann <em>Verbindungen → API → Verbinden</em> wählen.
            Den angezeigten Code (5 Minuten gültig) hier eintragen.
        </p>

        <form wire:submit="pair" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start">
            <div class="flex-1">
                <input
                    type="text"
                    wire:model="pairingCode"
                    placeholder="Pairing-Code"
                    autocomplete="off"
                    class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 font-mono text-sm uppercase focus:border-accent focus:outline-none"
                >
                @error('pairingCode')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex-1">
                <input
                    type="text"
                    wire:model="name"
                    placeholder="Name, z. B. Bar"
                    class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                >
                @error('name')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>

            <button
                type="submit"
                @disabled(! $configured)
                class="rounded-xl bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition active:scale-[0.98] disabled:opacity-50"
            >
                Koppeln
            </button>
        </form>
    </section>

    {{-- Tap to Pay --}}
    <section class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="font-display text-lg font-semibold">Tap to Pay am Handy</h2>
                <p class="mt-1 text-sm text-dim">
                    Karten direkt mit dem Gerät annehmen (WolfCash-App am iPhone oder Android-Handy mit NFC).
                    Dafür wird das SumUp-Konto einmal verbunden; die Geräte bekommen nur
                    kurzlebige Zugriffe.
                </p>
            </div>

            @if($connection)
                <button
                    wire:click="disconnectSumUp"
                    wire:confirm="SumUp-Konto trennen? Tap to Pay ist danach auf allen Geräten nicht mehr möglich."
                    class="shrink-0 rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                >
                    Trennen
                </button>
            @elseif($oauthConfigured)
                <a
                    href="{{ route('admin.sumup.connect', $club->is_default ? [] : ['club' => $club->id]) }}"
                    class="shrink-0 rounded-xl bg-accent px-4 py-2 text-center text-sm font-semibold text-accent-ink transition active:scale-[0.98]"
                >
                    Mit SumUp verbinden
                </a>
            @endif
        </div>

        @if(session('success'))
            <div class="mt-3 rounded-lg border border-free/40 bg-free-soft px-3 py-2 text-sm text-free">{{ session('success') }}</div>
        @endif

        @if(session('error'))
            <div class="mt-3 rounded-lg bg-occupied-soft px-3 py-2 text-sm text-occupied">{{ session('error') }}</div>
        @endif

        <div class="mt-3 text-sm">
            @if($connection)
                <p>
                    <span class="rounded-full bg-free/15 px-2.5 py-0.5 text-xs font-medium text-free">Verbunden</span>
                    <span class="ml-2 font-mono text-xs">{{ $connection->merchant_code }}</span>
                    <span class="ml-2 text-xs text-dim">seit {{ $connection->created_at->format('d.m.Y H:i') }}</span>
                </p>
            @elseif(! $oauthConfigured)
                <p class="text-dim">
                    Nicht eingerichtet: OAuth Client-ID und Client-Secret oben unter „SumUp-Zugangsdaten“
                    eintragen. Redirect-URL der OAuth-App bei SumUp:
                    <span class="break-all font-mono text-xs">{{ $redirectUri }}</span>
                </p>
            @else
                <p class="text-dim">Noch nicht verbunden.</p>
            @endif

            @unless($affiliateConfigured)
                <p class="mt-2 text-occupied">
                    Affiliate Key fehlt (im SumUp-Dashboard für die App-ID
                    <span class="font-mono">at.wolftech.wolfcash</span> anlegen und oben eintragen).
                </p>
            @endunless
        </div>
    </section>

    @error('remove')
        <div class="mb-4 rounded-lg bg-occupied-soft px-3 py-2 text-sm text-occupied">{{ $message }}</div>
    @enderror

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
            <tr>
                <th class="px-4 py-3 text-left font-medium">Name</th>
                <th class="px-4 py-3 text-left font-medium">Seriennummer</th>
                <th class="px-4 py-3 text-left font-medium">Kassengerät</th>
                <th class="px-4 py-3 text-left font-medium">Status</th>
                <th class="px-4 py-3 text-right font-medium">Aktionen</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-line">
            @forelse($readers as $reader)
                <tr wire:key="reader-{{ $reader->id }}" class="transition hover:bg-surface-2/40">
                    <td class="px-4 py-3 font-medium">
                        {{ $reader->name }}
                        @if($reader->model === 'virtual-solo')
                            <span class="ml-1 rounded-full bg-surface-2 px-2 py-0.5 text-xs text-dim">Virtuell</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-dim">{{ $reader->serial_number ?? '–' }}</td>
                    <td class="px-4 py-3">
                        <select
                            wire:change="assign({{ $reader->id }}, $event.target.value)"
                            class="rounded-lg border border-line bg-surface-2 px-2.5 py-1.5 text-sm focus:border-accent focus:outline-none"
                        >
                            <option value="">– kein Gerät –</option>
                            @foreach($devices as $device)
                                <option value="{{ $device->id }}" @selected($reader->device_id === $device->id)>
                                    {{ $device->name }}
                                </option>
                            @endforeach
                        </select>
                    </td>
                    <td class="px-4 py-3">
                        @if(isset($statuses[$reader->id]))
                            <span @class([
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                'bg-free/15 text-free' => $statuses[$reader->id]['online'],
                                'bg-occupied/15 text-occupied' => ! $statuses[$reader->id]['online'],
                            ])>
                                {{ $statuses[$reader->id]['label'] }}
                            </span>
                        @else
                            <button
                                wire:click="checkStatus({{ $reader->id }})"
                                class="text-xs font-medium text-dim underline decoration-dotted transition hover:text-accent"
                            >
                                Status prüfen
                            </button>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        <button
                            wire:click="remove({{ $reader->id }})"
                            wire:confirm="Terminal „{{ $reader->name }}“ entfernen? Es muss danach neu gekoppelt werden."
                            class="rounded-full border border-occupied/40 px-3 py-1 text-xs font-medium text-occupied transition hover:bg-occupied/10"
                        >
                            Entfernen
                        </button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-8 text-center text-dim">Noch kein Terminal gekoppelt.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

</div>
