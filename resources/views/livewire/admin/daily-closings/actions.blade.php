<div>
    <div class="flex flex-wrap items-center gap-2">
        @if($clubs->isNotEmpty())
            <select
                wire:model.live="clubId"
                aria-label="PDF und E-Mail für"
                class="rounded-full border border-line bg-surface px-4 py-2 text-sm focus:border-accent focus:outline-none"
            >
                <option value="">Alle Vereine</option>
                @foreach($clubs as $club)
                    <option value="{{ $club->id }}">Nur {{ $club->name }}</option>
                @endforeach
            </select>
        @endif

        <button
            type="button"
            wire:click="downloadPdf"
            wire:loading.attr="disabled"
            wire:target="downloadPdf"
            class="rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent disabled:opacity-50"
        >
            <span wire:loading.remove wire:target="downloadPdf">PDF herunterladen</span>
            <span wire:loading wire:target="downloadPdf">Wird erstellt …</span>
        </button>

        <button
            type="button"
            wire:click="toggleMailForm"
            class="rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent"
        >
            Per E-Mail senden
        </button>
    </div>

    @if(session('dailyClosingMailSent'))
        <p class="mt-2 text-sm font-medium text-free">{{ session('dailyClosingMailSent') }}</p>
    @endif

    @if($showMailForm)
        <div class="mt-3 rounded-xl border border-line bg-surface p-3">
            @if(! $mailConfigured)
                <p class="text-sm text-occupied">
                    E-Mail ist noch nicht eingerichtet. Ein Admin trägt den Mailserver unter
                    <span class="font-medium">Einstellungen → E-Mail</span> ein.
                </p>
            @else
                <form wire:submit="send" class="flex flex-col gap-2">
                    <div class="flex-1">
                        <label for="closing-mail-{{ $dailyClosingId }}" class="text-xs text-dim">Empfänger (mehrere durch Komma getrennt)</label>
                        <input
                            id="closing-mail-{{ $dailyClosingId }}"
                            type="text"
                            inputmode="email"
                            wire:model="recipients"
                            placeholder="buchhaltung@beispiel.at"
                            class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm"
                        >
                        @error('recipients')
                            <p class="mt-1 text-sm text-occupied">{{ $message }}</p>
                        @enderror
                    </div>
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
