/*
 * Verbindungsanzeige für Kassen und Arbeitsplätze (Seiten mit
 * body[data-connection-monitor]: Kasse, App, Kiosk, Küchenmonitor).
 *
 *  - Kein Netz (WLAN/Mobilfunk weg) oder Kassenserver antwortet nicht:
 *    Hinweis über der Seite, bis die Kasse wieder erreichbar ist.
 *  - Langsam: kleiner Hinweis, solange eine Anfrage länger als 4 s läuft.
 *
 * Erkannt über die Online-/Offline-Ereignisse des Browsers und über
 * Livewire-Anfragen (Netzwerkfehler, 502/504, sehr lange Laufzeit),
 * auch über das regelmäßige Nachfragen der Seiten. Danach wird alle
 * 3 s /up abgefragt. Ein Update (503) übernimmt update-overlay.js.
 *
 * Die Seite wird danach nicht neu geladen (ein noch nicht bonierter
 * Warenkorb bliebe sonst nicht erhalten), sondern aktualisiert.
 */

import { startUpdateOverlay } from './update-overlay';

const PING_URL = '/up';
const PING_TIMEOUT_MS = 5000;
const RETRY_MS = 3000;
const SLOW_AFTER_MS = 4000;
const STALLED_AFTER_MS = 15000;

const TEXTS = {
    offline: {
        title: 'Keine Netzwerkverbindung',
        text: 'Das Gerät hat kein WLAN bzw. kein Mobilfunknetz. Sobald die Verbindung zurück ist, geht es automatisch weiter.',
    },
    unreachable: {
        title: 'Kasse nicht erreichbar',
        text: 'Der Kassenserver antwortet gerade nicht. Es wird laufend neu versucht. Dauert es länger, WLAN prüfen oder den Admin informieren.',
    },
};

let overlay = null;
let banner = null;
let retryTimer = null;
let checking = false;
let pending = 0;
let slowTimer = null;
let stalledTimer = null;

const enabled = () => document.body?.hasAttribute('data-connection-monitor');
const updateRunning = () => Boolean(document.querySelector('[data-update-overlay]'));

function renderOverlay() {
    overlay = document.createElement('div');
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-live', 'assertive');
    overlay.dataset.connectionOverlay = '';
    overlay.className = 'fixed inset-0 z-[9995] flex items-center justify-center bg-black/60 p-6 backdrop-blur-sm';
    overlay.innerHTML = `
        <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-6 text-center text-fg shadow-xl">
            <div class="mx-auto mb-5 flex size-12 items-center justify-center rounded-full bg-occupied/15 text-occupied">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-6" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.288 15.038a5.25 5.25 0 0 1 7.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 0 1 1.06 0Z" />
                    <path stroke-linecap="round" d="M3 3l18 18" />
                </svg>
            </div>
            <p class="font-display text-lg font-semibold" data-connection-title></p>
            <p class="mt-2 text-sm text-dim" data-connection-text></p>
            <p class="mt-3 text-xs text-dim">
                Wurde gerade etwas boniert oder kassiert, danach in der Tischübersicht prüfen, ob es angekommen ist.
            </p>
            <button type="button" data-connection-retry
                class="mt-5 w-full rounded-xl border border-line px-4 py-2.5 text-sm font-semibold transition hover:border-accent hover:text-accent">
                Erneut versuchen
            </button>
        </div>`;
    overlay.querySelector('[data-connection-retry]').addEventListener('click', () => check());
    document.body.appendChild(overlay);
}

function showOverlay(kind) {
    if (updateRunning()) return;

    if (!overlay) {
        renderOverlay();
        document.activeElement?.blur?.();
    }

    overlay.querySelector('[data-connection-title]').textContent = TEXTS[kind].title;
    overlay.querySelector('[data-connection-text]').textContent = TEXTS[kind].text;

    scheduleRetry();
}

function hideOverlay() {
    clearTimeout(retryTimer);
    retryTimer = null;

    if (!overlay) return;

    overlay.remove();
    overlay = null;

    // Daten auffrischen, die während des Ausfalls geändert wurden.
    window.Livewire?.all?.().forEach((component) => {
        try {
            component.$wire?.$refresh?.();
        } catch (e) {
            // Komponente bereits entfernt.
        }
    });
}

function scheduleRetry() {
    clearTimeout(retryTimer);
    retryTimer = setTimeout(() => check(), RETRY_MS);
}

function setSlow(slow) {
    if (slow && !banner && !overlay) {
        banner = document.createElement('div');
        banner.setAttribute('role', 'status');
        banner.className = 'pointer-events-none fixed inset-x-0 bottom-4 z-[9994] flex justify-center px-4';
        banner.innerHTML = `
            <span class="flex items-center gap-2 rounded-full border border-line bg-surface px-4 py-2 text-xs font-medium text-fg shadow-lg">
                <span class="size-3 animate-spin rounded-full border-2 border-line border-t-accent"></span>
                Verbindung langsam …
            </span>`;
        document.body.appendChild(banner);
    }

    if (!slow && banner) {
        banner.remove();
        banner = null;
    }
}

/**
 * Ist die Kasse erreichbar? Zeigt bzw. entfernt den Hinweis.
 */
async function check() {
    if (checking || !enabled()) return;

    if (navigator.onLine === false) {
        showOverlay('offline');
        return;
    }

    checking = true;

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), PING_TIMEOUT_MS);

    let status = null;

    try {
        const response = await fetch(PING_URL, {
            cache: 'no-store',
            credentials: 'same-origin',
            signal: controller.signal,
        });
        status = response.status;
    } catch (e) {
        // Netzwerkfehler oder Zeitüberschreitung.
    } finally {
        clearTimeout(timeout);
        checking = false;
    }

    if (status === 503) {
        hideOverlay();
        startUpdateOverlay();
        return;
    }

    if (status !== null && status < 500) {
        hideOverlay();
        return;
    }

    showOverlay(navigator.onLine === false ? 'offline' : 'unreachable');
}

function requestStarted() {
    pending++;

    if (pending === 1) {
        slowTimer = setTimeout(() => setSlow(true), SLOW_AFTER_MS);
        stalledTimer = setTimeout(() => check(), STALLED_AFTER_MS);
    }
}

function requestFinished() {
    pending = Math.max(0, pending - 1);

    if (pending === 0) {
        clearTimeout(slowTimer);
        clearTimeout(stalledTimer);
        setSlow(false);
    }
}

function listenToLivewire(Livewire) {
    Livewire.interceptRequest?.(({ onSend, onFailure, onError, onFinish }) => {
        if (!enabled()) return;

        let finished = false;
        const finish = () => {
            if (finished) return;
            finished = true;
            requestFinished();
        };

        onSend(() => requestStarted());
        onFinish(finish);

        onFailure(() => {
            finish();
            check();
        });

        onError(({ response, preventDefault }) => {
            if (response?.status === 502 || response?.status === 504) {
                preventDefault();
                check();
            }
        });
    });
}

if (window.Livewire) {
    listenToLivewire(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => listenToLivewire(window.Livewire), { once: true });
}

window.addEventListener('offline', () => enabled() && showOverlay('offline'));
window.addEventListener('online', () => enabled() && check());

// Zurück aus dem Hintergrund (Handy entsperrt, App wieder vorne).
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && enabled()) check();
});
