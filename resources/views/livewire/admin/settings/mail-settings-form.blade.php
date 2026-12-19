@php
    $input = 'w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-fg outline-none transition focus:border-accent';
@endphp

<section class="rounded-2xl border border-line bg-surface p-5">

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="font-display text-lg font-semibold">E-Mail</h2>
            <p class="mt-1 text-sm text-dim">
                Mailserver für den Versand des Tagesabschlusses (z. B. von der Kasse mit Bildschirm aus).
                Die Daten bekommst du von deinem E-Mail-Anbieter (SMTP).
            </p>
        </div>
        <span @class([
            'rounded-full px-2.5 py-0.5 text-xs font-medium',
            'bg-free/15 text-free' => $configured,
            'bg-surface-2 text-dim' => ! $configured,
        ])>
            {{ $configured ? 'Eingerichtet' : 'Nicht eingerichtet' }}
        </span>
    </div>

    @if(session('mailSettingsSaved'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free-soft px-4 py-3 text-sm text-free">{{ session('mailSettingsSaved') }}</div>
    @endif

    <form wire:submit="save" class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="mailHost" class="mb-2 block text-sm font-medium">SMTP-Server</label>
                <input id="mailHost" type="text" wire:model="host" placeholder="z. B. smtp.world4you.com" autocomplete="off" class="{{ $input }}">
                @error('host') <p class="mt-1 text-sm text-occupied">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="mailEncryption" class="mb-2 block text-sm font-medium">Verschlüsselung</label>
                    <select id="mailEncryption" wire:model.live="encryption" class="{{ $input }}">
                        @foreach($encryptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="mailPort" class="mb-2 block text-sm font-medium">Port</label>
                    <input id="mailPort" type="number" min="1" max="65535" wire:model="port" class="{{ $input }}">
                    @error('port') <p class="mt-1 text-sm text-occupied">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="mailUsername" class="mb-2 block text-sm font-medium">Benutzername</label>
                <input id="mailUsername" type="text" wire:model="username" autocomplete="off" placeholder="meist die E-Mail-Adresse" class="{{ $input }}">
            </div>

            <div>
                <label for="mailPassword" class="mb-2 block text-sm font-medium">Passwort</label>
                <input id="mailPassword" type="password" wire:model="password" autocomplete="new-password"
                       placeholder="{{ $hasPassword ? '•••••• gespeichert – leer lassen zum Behalten' : '' }}" class="{{ $input }}">
                @if($hasPassword)
                    <label class="mt-2 flex items-center gap-2 text-xs text-dim">
                        <input type="checkbox" wire:model="removePassword" class="h-4 w-4 rounded border-line bg-surface-2">
                        Gespeichertes Passwort entfernen
                    </label>
                @endif
            </div>

            <div>
                <label for="mailFromAddress" class="mb-2 block text-sm font-medium">Absender-Adresse</label>
                <input id="mailFromAddress" type="email" wire:model="fromAddress" placeholder="kasse@beispiel.at" class="{{ $input }}">
                @error('fromAddress') <p class="mt-1 text-sm text-occupied">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="mailFromName" class="mb-2 block text-sm font-medium">Absender-Name</label>
                <input id="mailFromName" type="text" wire:model="fromName" placeholder="{{ \App\Support\Branding::name() }}" class="{{ $input }}">
            </div>
        </div>

        <div>
            <label for="mailRecipients" class="mb-2 block text-sm font-medium">Empfänger für den Tagesabschluss</label>
            <input id="mailRecipients" type="text" wire:model="recipients" placeholder="buchhaltung@beispiel.at, chef@beispiel.at" class="{{ $input }}">
            <p class="mt-1 text-xs text-dim">Wird beim Versand vorgeschlagen und kann dort geändert werden. Mehrere Adressen durch Komma trennen.</p>
            @error('recipients') <p class="mt-1 text-sm text-occupied">{{ $message }}</p> @enderror
        </div>

        <div class="flex justify-end">
            <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="rounded-xl bg-accent px-5 py-3 text-sm font-semibold text-accent-ink transition active:scale-[0.98] disabled:opacity-50">
                <span wire:loading.remove wire:target="save">E-Mail-Einstellungen speichern</span>
                <span wire:loading wire:target="save">Wird gespeichert …</span>
            </button>
        </div>
    </form>

    @if($configured)
        <form wire:submit="sendTest" class="mt-5 rounded-xl bg-surface-2 p-4">
            <p class="font-medium">Test-Mail senden</p>
            <p class="mt-1 text-sm text-dim">Prüft mit den gespeicherten Einstellungen, ob der Versand klappt.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                <input type="email" wire:model="testRecipient" placeholder="deine@adresse.at" class="{{ $input }}">
                <button type="submit" wire:loading.attr="disabled" wire:target="sendTest"
                        class="shrink-0 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-medium transition hover:border-accent hover:text-accent disabled:opacity-50">
                    <span wire:loading.remove wire:target="sendTest">Test-Mail senden</span>
                    <span wire:loading wire:target="sendTest">Wird gesendet …</span>
                </button>
            </div>
            @error('testRecipient') <p class="mt-2 text-sm text-occupied">{{ $message }}</p> @enderror
            @if(session('mailTestSent'))
                <p class="mt-2 text-sm font-medium text-free">{{ session('mailTestSent') }}</p>
            @endif
        </form>
    @endif
</section>
