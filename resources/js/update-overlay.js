/*
 * Lade-Overlay während einer Update-Installation – auf jeder offenen
 * Seite: Kassen, Küchenmonitor, App, Kiosk, Gäste-Bestellung, Admin.
 *
 * Ausgelöst durch
 *  - das Reverb-Signal "update.started" (Admin klickt "installieren"),
 *  - eine 503-Antwort auf eine Livewire-Anfrage (Wartungsmodus, z. B.
 *    bei der nächtlichen Installation oder wenn Reverb nicht ankam),
 *  - das Fenster-Ereignis "update-install-started" bzw. ein Element
 *    [data-update-installing] (Admin-Seite "Updates").
 *
 * Danach wird alle 3 s /system/update-status abgefragt. Ist die Kasse
 * nicht erreichbar (Wartungsmodus, Dienste starten neu), wird gewartet;
 * sobald sie antwortet und nichts mehr läuft, lädt die Seite neu.
 */

const STATUS_URL = '/system/update-status';
const POLL_MS = 3000;
const GIVE_UP_MS = 35 * 60 * 1000;

const TEXTS = {
    waiting: 'Update wird installiert …',
    down: 'Kasse startet neu …',
    back: 'Wieder erreichbar – lade neu …',
};

let overlay = null;
let title = null;
let startedAt = 0;

function render() {
    overlay = document.createElement('div');
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-live', 'polite');
    overlay.setAttribute('aria-label', 'Update wird installiert');
    overlay.dataset.updateOverlay = '';
    overlay.className = 'fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm';
    overlay.innerHTML = `
        <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-center text-fg shadow-xl">
            <div class="mx-auto mb-5 h-12 w-12 animate-spin rounded-full border-4 border-line border-t-accent"></div>
            <p class="font-display text-lg font-semibold" data-update-title></p>
            <p class="mt-2 text-sm text-dim">
                WolfCash wird aktualisiert. Das dauert meist ein bis zwei Minuten –
                die Seite lädt automatisch neu, sobald es weitergeht.
            </p>
        </div>`;
    title = overlay.querySelector('[data-update-title]');
    document.body.appendChild(overlay);
}

function phase(name) {
    title.textContent = TEXTS[name];
}

export function startUpdateOverlay() {
    if (overlay) return;

    render();
    phase('waiting');
    startedAt = Date.now();

    // Offene Eingaben/Dialoge darunter sollen nicht mehr bedienbar sein.
    document.activeElement?.blur?.();

    setTimeout(tick, POLL_MS);
}

async function tick() {
    let busy = null;

    try {
        const response = await fetch(STATUS_URL, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin',
        });
        const json = (response.headers.get('content-type') || '').includes('application/json');

        if (response.ok && json) {
            busy = Boolean((await response.json()).busy);
        }
    } catch (e) {
        // Netzwerkfehler: Server startet gerade neu.
    }

    if (busy === false || Date.now() - startedAt > GIVE_UP_MS) {
        phase('back');
        window.location.reload();
        return;
    }

    phase(busy === null ? 'down' : 'waiting');
    setTimeout(tick, POLL_MS);
}

function listenToLivewire(Livewire) {
    Livewire.interceptRequest?.(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response?.status === 503) {
                preventDefault();
                startUpdateOverlay();
            }
        });
    });
}

function listenToReverb() {
    window.Echo?.channel('system').listen('.update.started', startUpdateOverlay);
}

window.addEventListener('update-install-started', startUpdateOverlay);

if (window.Livewire) {
    listenToLivewire(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => listenToLivewire(window.Livewire), { once: true });
}

listenToReverb();

function checkPage() {
    if (document.querySelector('[data-update-installing]')) startUpdateOverlay();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', checkPage, { once: true });
} else {
    checkPage();
}
document.addEventListener('livewire:navigated', checkPage);
