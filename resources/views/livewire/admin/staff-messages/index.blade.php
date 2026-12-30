<div>

    <div class="mb-5">
        <h1 class="font-display text-2xl font-semibold tracking-tight">Nachrichten</h1>
        <p class="mt-1 text-sm text-dim">
            Nachricht an Kellner und Arbeitsplätze senden. Sie erscheint sofort als Popup in der geöffneten Kasse
            und muss dort mit „Gelesen“ bestätigt werden. Geräte, auf denen die Kasse gerade nicht offen ist,
            sehen sie beim nächsten Öffnen (bis {{ \App\Models\StaffMessage::VISIBLE_HOURS }} Stunden nach dem Senden).
        </p>
    </div>

    @if(session('messageSent'))
        <div class="mb-4 rounded-xl border border-free/40 bg-free/10 px-4 py-3 text-sm text-free">
            {{ session('messageSent') }}
        </div>
    @endif

    @if($paused)
        <p class="mb-6 rounded-2xl border border-line bg-surface p-5 text-sm text-dim">
            Dein Verein ist gerade pausiert. Nachrichten an die Kasse kannst du wieder senden, sobald er kassiert.
        </p>
    @else
    <form wire:submit="send" class="mb-6 rounded-2xl border border-line bg-surface p-5">
        <div>
            <label for="messageBody" class="mb-1.5 block text-sm font-medium">Nachricht</label>
            <textarea
                id="messageBody"
                wire:model="body"
                rows="3"
                maxlength="{{ \App\Models\StaffMessage::MAX_LENGTH }}"
                placeholder="z. B. Tisch 12 wartet auf die Rechnung"
                class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm focus:border-accent focus:outline-none"
            ></textarea>
            @error('body')
                <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
            @enderror
        </div>

        <fieldset class="mt-4">
            <legend class="mb-1.5 text-sm font-medium">Empfänger</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <label class="flex items-center gap-2">
                    <input type="radio" wire:model.live="audience" value="{{ \App\Models\StaffMessage::AUDIENCE_ALL }}" class="accent-accent">
                    Alle
                </label>
                <label class="flex items-center gap-2">
                    <input type="radio" wire:model.live="audience" value="{{ \App\Models\StaffMessage::AUDIENCE_AREA }}" class="accent-accent">
                    Bereich
                </label>
                <label class="flex items-center gap-2">
                    <input type="radio" wire:model.live="audience" value="{{ \App\Models\StaffMessage::AUDIENCE_DEVICES }}" class="accent-accent">
                    Einzelne Geräte
                </label>
            </div>
        </fieldset>

        @if($audience === \App\Models\StaffMessage::AUDIENCE_AREA)
            <div class="mt-3">
                <select
                    wire:model="area"
                    aria-label="Bereich"
                    class="w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm focus:border-accent focus:outline-none sm:w-auto"
                >
                    @foreach($areaLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('area')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if($audience === \App\Models\StaffMessage::AUDIENCE_DEVICES)
            <div class="mt-3">
                @if($devices->isEmpty())
                    <p class="text-sm text-dim">Keine freigegebenen Geräte (Admin → Geräte).</p>
                @else
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($devices as $device)
                            <label class="flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm">
                                <input type="checkbox" wire:model="deviceIds" value="{{ $device->id }}" class="accent-accent">
                                <span class="min-w-0 flex-1 truncate">{{ $device->name }}</span>
                                @if($device->last_seen_at)
                                    <span class="shrink-0 text-xs text-dim">{{ $device->last_seen_at->diffForHumans(short: true) }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                @endif
                @error('deviceIds')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
                @error('deviceIds.*')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <button
            type="submit"
            wire:loading.attr="disabled"
            class="mt-5 rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong disabled:opacity-60"
        >
            Senden
        </button>
    </form>
    @endif

    <h2 class="mb-3 font-display text-lg font-semibold">Gesendet</h2>

    @if($messages->isEmpty())
        <p class="text-sm text-dim">Noch keine Nachrichten.</p>
    @else
        <ul class="space-y-3">
            @foreach($messages as $sent)
                <li wire:key="sent-{{ $sent->id }}" class="rounded-2xl border border-line p-4 text-sm">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 text-xs text-dim">
                        <span>
                            {{ $sent->created_at->format('d.m.Y H:i') }} · {{ $sent->sender?->name ?? 'Unbekannt' }}
                            → {{ $sent->audienceLabel() }}
                        </span>
                        <span>
                            @if($sent->reads->isEmpty())
                                noch nicht gelesen
                            @else
                                gelesen: {{ $sent->reads->map->readerName()->join(', ') }}
                            @endif
                        </span>
                    </div>
                    <p class="mt-2 whitespace-pre-line break-words">{{ $sent->body }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</div>
