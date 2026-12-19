{{--
    Nachrichten-Popup für Kassen und Arbeitsplätze. Neue Nachrichten
    kommen über das Reverb-Signal sofort, sonst über das Nachfragen
    alle 30 Sekunden.

    Zusätzlich sofort nachfragen, wenn die Seite wieder sichtbar wird
    oder die Echtzeit-Verbindung neu steht: iOS friert die App im
    Hintergrund ein, Signale aus dieser Zeit gehen verloren.
--}}
<div
    wire:poll.30s
    x-data="{
        init() {
            const refresh = () => this.$wire.$refresh();

            const listen = (attempt = 0) => {
                if (! window.Echo) {
                    if (attempt < 20) setTimeout(() => listen(attempt + 1), 500);

                    return;
                }

                window.Echo.channel('floor').listen('.messages.sent', refresh);
                window.Echo.connector?.pusher?.connection?.bind('connected', refresh);
            };

            listen();

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') refresh();
            });

            window.addEventListener('pageshow', (event) => {
                if (event.persisted) refresh();
            });
        },
    }"
>
    @if($message)
        <div
            wire:key="staff-message-{{ $message->id }}"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="staff-message-title"
            class="fixed inset-0 z-[9990] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm"
            x-init="navigator.vibrate?.([200, 100, 200])"
        >
            <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-fg shadow-xl">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent/15 text-accent">
                        <flux:icon.chat-bubble-left-ellipsis class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <p id="staff-message-title" class="font-display text-lg font-semibold">Nachricht</p>
                        <p class="text-xs text-dim">
                            {{ $message->sender?->name ?? 'Admin' }} · {{ $message->created_at->format('H:i') }} Uhr
                        </p>
                    </div>
                </div>

                <p class="mt-4 whitespace-pre-line break-words text-base">{{ $message->body }}</p>

                <button
                    type="button"
                    wire:click="markRead({{ $message->id }})"
                    wire:loading.attr="disabled"
                    class="mt-6 w-full rounded-xl bg-accent px-4 py-3 text-sm font-semibold text-accent-ink transition hover:opacity-90 disabled:opacity-60"
                >
                    {{ $remaining > 0 ? 'Gelesen – nächste Nachricht ('.$remaining.')' : 'Gelesen' }}
                </button>
            </div>
        </div>
    @endif
</div>
