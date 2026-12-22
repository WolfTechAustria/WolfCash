<div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">RKSV</h1>
        <p class="mt-1 text-sm text-dim">
            Registrierkassensicherheit je Verein: Jeder Verein mit eingeschalteter RKSV ist eine eigene Registrierkasse,
            alle Geräte sind Eingabestationen. Signiert wird über A-Trust (a.sign RK). Vereine ohne Kasse kassieren wie bisher.
        </p>
    </div>

    @if(session('rksvMessage'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">{{ session('rksvMessage') }}</div>
    @endif

    <div class="flex flex-col gap-6">
        @foreach($sections as $section)
            @php
                $club = $section['club'];
                $register = $section['register'];
            @endphp

            <section wire:key="rksv-club-{{ $club->id }}" class="rounded-2xl border border-line bg-surface p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-display text-lg font-semibold">
                            {{ $isMulti ? $club->name : 'Registrierkasse' }}
                        </h2>
                        @if($register)
                            <p class="mt-0.5 text-sm text-dim">
                                Kasse <strong>{{ $register->register_id }}</strong>
                                · {{ $register->statusLabel() }} · {{ $register->environmentLabel() }}
                            </p>
                        @else
                            <p class="mt-0.5 text-sm text-dim">RKSV ist für {{ $isMulti ? 'diesen Verein' : 'diese Kasse' }} nicht eingeschaltet.</p>
                        @endif
                    </div>

                    @if(! $register && $formClubId !== $club->id)
                        <button type="button" wire:click="openForm({{ $club->id }})"
                                class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong">
                            Kasse einrichten
                        </button>
                    @endif
                </div>

                @error('rksv.'.($register?->id ?? 0))
                    <div class="mt-3 rounded-lg border border-occupied/40 bg-occupied/10 px-3 py-2 text-sm text-occupied">{{ $message }}</div>
                @enderror

                {{-- Formular: Kasse einrichten / Zugangsdaten ändern --}}
                @if($formClubId === $club->id)
                    <form wire:submit="save" class="mt-4 grid gap-4 rounded-xl border border-line bg-surface-2 p-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label for="rksv-id" class="text-xs font-medium text-dim">Kassen-ID</label>
                            <input id="rksv-id" type="text" wire:model="registerId" maxlength="30"
                                   class="rounded-lg border border-line bg-surface px-3 py-2 text-sm uppercase focus:border-accent focus:outline-none">
                            <span class="text-xs text-dim">Wird bei FinanzOnline registriert und steht auf jedem Beleg.</span>
                            @error('registerId') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex flex-col gap-1">
                            <label for="rksv-env" class="text-xs font-medium text-dim">Umgebung</label>
                            <select id="rksv-env" wire:model="environment"
                                    class="rounded-lg border border-line bg-surface px-3 py-2 text-sm focus:border-accent focus:outline-none">
                                <option value="production">A-Trust Produktion</option>
                                <option value="test">A-Trust Testumgebung</option>
                            </select>
                            @error('environment') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex flex-col gap-1">
                            <label for="rksv-user" class="text-xs font-medium text-dim">A-Trust-Benutzername</label>
                            <input id="rksv-user" type="text" wire:model="username" maxlength="100" autocomplete="off"
                                   class="rounded-lg border border-line bg-surface px-3 py-2 text-sm focus:border-accent focus:outline-none">
                            @error('username') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex flex-col gap-1">
                            <label for="rksv-pass" class="text-xs font-medium text-dim">A-Trust-Passwort</label>
                            <input id="rksv-pass" type="password" wire:model="password" maxlength="200" autocomplete="new-password"
                                   class="rounded-lg border border-line bg-surface px-3 py-2 text-sm focus:border-accent focus:outline-none">
                            @if($register)
                                <span class="text-xs text-dim">Leer lassen, um das gespeicherte Passwort zu behalten.</span>
                            @endif
                            @error('password') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex gap-2 sm:col-span-2">
                            <button type="submit" class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-accent-ink hover:bg-accent-strong">
                                Speichern und Verbindung testen
                            </button>
                            <button type="button" wire:click="cancelForm" class="rounded-lg border border-line px-4 py-2 text-sm hover:border-accent">
                                Abbrechen
                            </button>
                        </div>
                    </form>
                @endif

                @if($register?->isSetup() && $formClubId !== $club->id)
                    <div class="mt-4 rounded-xl border border-line bg-surface-2 p-4 text-sm">
                        <p>
                            A-Trust-Benutzer: <strong>{{ $register->atrust_username }}</strong>
                            @if($register->certificate_serial)
                                · Zertifikat <span class="font-mono">{{ $register->certificate_serial }}</span>
                            @else
                                · <span class="text-occupied">Verbindung noch nicht erfolgreich getestet</span>
                            @endif
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" wire:click="openForm({{ $club->id }})" class="rounded-lg border border-line px-3 py-1.5 hover:border-accent">Zugangsdaten ändern</button>
                            <button type="button" wire:click="testConnection({{ $register->id }})" class="rounded-lg border border-line px-3 py-1.5 hover:border-accent">Verbindung testen</button>
                            <button type="button" wire:click="start({{ $register->id }})"
                                    wire:confirm="Kasse {{ $register->register_id }} jetzt in Betrieb nehmen? Der Startbeleg wird signiert, ab dann bekommt jede Zahlung dieses Vereins einen RKSV-Beleg."
                                    class="rounded-lg bg-accent px-3 py-1.5 font-semibold text-accent-ink hover:bg-accent-strong">
                                Startbeleg erstellen
                            </button>
                        </div>
                    </div>
                @endif

                @if($register?->isActive())
                    @if($register->failed_since)
                        @php $hours = $register->failed_since->diffInHours(now()); @endphp
                        <div class="mt-4 rounded-xl border border-occupied/50 bg-occupied/10 p-4 text-sm">
                            <p class="font-semibold text-occupied">Signatur ausgefallen seit {{ $register->failed_since->format('d.m.Y H:i') }}</p>
                            <p class="mt-1 text-dim">
                                Es wird weiter kassiert, die Belege tragen „Sicherheitseinrichtung ausgefallen“. Sobald A-Trust wieder antwortet,
                                wird automatisch ein Sammelbeleg signiert.
                                @if($hours >= $failureHours)
                                    <strong class="text-occupied">Der Ausfall dauert länger als {{ $failureHours }} Stunden: Bitte bei FinanzOnline melden.</strong>
                                @endif
                            </p>
                            @if($register->last_error)
                                <p class="mt-1 text-xs text-dim">Letzter Fehler: {{ $register->last_error }}</p>
                            @endif
                            <button type="button" wire:click="recover({{ $register->id }})" class="mt-2 rounded-lg border border-line px-3 py-1.5 hover:border-accent">Jetzt erneut versuchen</button>
                        </div>
                    @endif

                    @foreach($section['toCheck'] as $receipt)
                        <div wire:key="rksv-check-{{ $receipt->id }}" class="mt-4 flex flex-wrap items-center gap-4 rounded-xl border border-accent/40 bg-accent/10 p-4 text-sm">
                            <x-rksv-qr :content="$receipt->machineCode()" :size="150" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold">{{ $receipt->label() }} Nr. {{ $receipt->receipt_number }} prüfen</p>
                                <p class="mt-1 text-dim">
                                    Den QR-Code mit der App <strong>BMF Belegcheck</strong> scannen.
                                    @if($receipt->type === \App\Models\RksvReceipt::TYPE_START)
                                        Vorher die Kasse bei FinanzOnline registrieren (Daten unten).
                                    @else
                                        Den Jahresbeleg ausdrucken und 7 Jahre aufbewahren.
                                    @endif
                                </p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <a href="{{ route('admin.rksv.receipt', $receipt) }}" target="_blank" class="rounded-lg border border-line px-3 py-1.5 hover:border-accent">Beleg drucken</a>
                                    <button type="button" wire:click="markChecked({{ $receipt->id }})" class="rounded-lg bg-accent px-3 py-1.5 font-semibold text-accent-ink hover:bg-accent-strong">Als geprüft markieren</button>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        <div class="rounded-xl border border-line bg-surface-2 p-4 text-sm">
                            <h3 class="font-semibold">Daten für FinanzOnline</h3>
                            <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1">
                                <dt class="text-dim">Kassen-ID</dt>
                                <dd class="font-mono break-all">{{ $register->register_id }}</dd>
                                <dt class="text-dim">AES-Schlüssel</dt>
                                <dd class="font-mono break-all" x-data="{ show: false }">
                                    <span x-show="show">{{ $register->aesKeyBase64() }}</span>
                                    <button type="button" x-show="! show" x-on:click="show = true" class="text-xs underline decoration-dotted hover:text-accent">anzeigen</button>
                                </dd>
                                <dt class="text-dim">Signatureinheit</dt>
                                <dd>A-Trust ({{ $zda }}), Zertifikat <span class="font-mono break-all">{{ $register->certificate_serial }}</span></dd>
                                <dt class="text-dim">In Betrieb seit</dt>
                                <dd>{{ $register->started_at?->format('d.m.Y H:i') }}</dd>
                            </dl>
                        </div>

                        <div class="rounded-xl border border-line bg-surface-2 p-4 text-sm">
                            <h3 class="font-semibold">Belege</h3>
                            <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1">
                                <dt class="text-dim">Anzahl</dt>
                                <dd>{{ $register->receipts_count }}</dd>
                                <dt class="text-dim">Umsatzzähler</dt>
                                <dd>{{ number_format($register->turnover_cents / 100, 2, ',', '.') }} EUR</dd>
                            </dl>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <a href="{{ route('admin.rksv.dep', $register) }}" class="rounded-lg border border-line px-3 py-1.5 hover:border-accent">DEP exportieren</a>
                                <button type="button" wire:click="nullReceipt({{ $register->id }})" class="rounded-lg border border-line px-3 py-1.5 hover:border-accent">Nullbeleg erstellen</button>
                                <button type="button" wire:click="close({{ $register->id }})"
                                        wire:confirm="Kasse {{ $register->register_id }} endgültig außer Betrieb nehmen? Der Schlussbeleg wird signiert, danach kassiert der Verein ohne RKSV. Die Kasse muss bei FinanzOnline abgemeldet werden."
                                        class="rounded-lg border border-occupied/50 px-3 py-1.5 text-occupied hover:bg-occupied/10">
                                    Außer Betrieb nehmen
                                </button>
                            </div>
                        </div>
                    </div>

                    @if($section['recent']->isNotEmpty())
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-left text-xs text-dim">
                                    <tr>
                                        <th class="py-1.5 pr-3">Nr.</th>
                                        <th class="py-1.5 pr-3">Art</th>
                                        <th class="py-1.5 pr-3">Zeit</th>
                                        <th class="py-1.5 pr-3 text-right">Betrag</th>
                                        <th class="py-1.5 pr-3">Signatur</th>
                                        <th class="py-1.5"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($section['recent'] as $receipt)
                                        <tr wire:key="rksv-receipt-{{ $receipt->id }}" class="border-t border-line/60">
                                            <td class="py-1.5 pr-3 font-mono">{{ $receipt->receipt_number }}</td>
                                            <td class="py-1.5 pr-3">{{ $receipt->label() }}</td>
                                            <td class="py-1.5 pr-3">{{ $receipt->signed_at->format('d.m.Y H:i:s') }}</td>
                                            <td class="py-1.5 pr-3 text-right">{{ number_format($receipt->total(), 2, ',', '.') }}</td>
                                            <td class="py-1.5 pr-3">
                                                @if($receipt->signature_failed)
                                                    <span class="text-occupied">ausgefallen</span>
                                                @else
                                                    <span class="text-free">signiert</span>
                                                @endif
                                            </td>
                                            <td class="py-1.5 text-right">
                                                <a href="{{ route('admin.rksv.receipt', $receipt) }}" target="_blank" class="text-xs underline decoration-dotted hover:text-accent">anzeigen</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif

                @if($section['closed']->isNotEmpty())
                    <div class="mt-4 text-sm text-dim">
                        Außer Betrieb:
                        @foreach($section['closed'] as $closed)
                            <span wire:key="rksv-closed-{{ $closed->id }}">
                                {{ $closed->register_id }} ({{ $closed->started_at?->format('d.m.Y') }} – {{ $closed->closed_at?->format('d.m.Y') }},
                                <a href="{{ route('admin.rksv.dep', $closed) }}" class="underline decoration-dotted hover:text-accent">DEP</a>)@if(! $loop->last), @endif
                            </span>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</div>
