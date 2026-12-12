/*
 * Kiosk-Modus für All-in-One-Kassengeräte (deploy/install.sh --kiosk).
 *
 * Der Vollbild-Browser auf dem Gerät hat weder Adressleiste noch
 * Tastatur. Aktiv nur mit dem Cookie wolfcash_kiosk=1, den /kiosk/start
 * setzt; auf allen anderen Geräten passiert hier nichts.
 *
 * - Bildschirmtastatur (QWERTZ bzw. Ziffernblock), sobald ein
 *   Eingabefeld angetippt wird. Felder mit data-no-kiosk-keyboard
 *   werden übersprungen.
 * - Start-Knopf unten links, zurück zur Startseite (Kasse / Anmelden).
 */

const ACTIVE = document.cookie.split('; ').includes('wolfcash_kiosk=1');

const TEXT_TYPES = ['text', 'search', 'email', 'url', 'tel', 'password', 'number'];

const LAYOUTS = {
    lower: [
        ['q', 'w', 'e', 'r', 't', 'z', 'u', 'i', 'o', 'p', 'ü'],
        ['a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l', 'ö', 'ä'],
        ['{shift}', 'y', 'x', 'c', 'v', 'b', 'n', 'm', 'ß', '{bksp}'],
        ['{sym}', '@', '{space}', ',', '.', '-', '{enter}', '{hide}'],
    ],
    upper: [
        ['Q', 'W', 'E', 'R', 'T', 'Z', 'U', 'I', 'O', 'P', 'Ü'],
        ['A', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L', 'Ö', 'Ä'],
        ['{shift}', 'Y', 'X', 'C', 'V', 'B', 'N', 'M', '?', '{bksp}'],
        ['{sym}', '@', '{space}', ',', '.', '-', '{enter}', '{hide}'],
    ],
    symbols: [
        ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'],
        ['€', '&', '/', ':', ';', '(', ')', '"', "'", '#'],
        ['%', '+', '=', '_', '*', '!', '?', '<', '>', '{bksp}'],
        ['{abc}', '@', '{space}', ',', '.', '-', '{enter}', '{hide}'],
    ],
    numeric: [
        ['7', '8', '9', '{bksp}'],
        ['4', '5', '6', '-'],
        ['1', '2', '3', '{enter}'],
        ['{dec}', '0', '{hide}'],
    ],
};

const LABELS = {
    '{shift}': '⇧',
    '{bksp}': '⌫',
    '{space}': 'Leertaste',
    '{enter}': '⏎',
    '{hide}': '⌨︎ ▾',
    '{sym}': '?123',
    '{abc}': 'ABC',
};

const STYLE = `
.wc-kiosk-home{position:fixed;left:12px;bottom:12px;z-index:2147483000;width:52px;height:52px;border-radius:9999px;border:1px solid rgba(255,255,255,.25);background:rgba(24,24,27,.75);color:#fff;font-size:24px;line-height:1;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,0,0,.35);touch-action:manipulation}
.wc-kiosk-kb{position:fixed;left:0;right:0;bottom:0;z-index:2147483001;background:#18181b;border-top:1px solid #3f3f46;padding:8px;display:none;flex-direction:column;gap:6px;user-select:none;-webkit-user-select:none;touch-action:manipulation;box-shadow:0 -6px 20px rgba(0,0,0,.4)}
.wc-kiosk-kb.wc-open{display:flex}
.wc-kiosk-kb.wc-numeric{left:auto;width:min(420px,100%);border-left:1px solid #3f3f46;border-top-left-radius:12px}
.wc-kiosk-row{display:flex;gap:6px;justify-content:center}
.wc-kiosk-key{flex:1 1 0;max-width:96px;min-height:54px;border-radius:8px;border:0;background:#3f3f46;color:#fafafa;font:500 22px/1 system-ui,sans-serif;padding:0 4px}
.wc-kiosk-key:active,.wc-kiosk-key.wc-on{background:#71717a}
.wc-kiosk-key.wc-wide{flex-grow:1.6;max-width:150px;font-size:18px}
.wc-kiosk-key.wc-space{flex-grow:5;max-width:none;font-size:16px}
.wc-kiosk-key.wc-enter{background:#2563eb}
.wc-kiosk-kb.wc-numeric .wc-kiosk-key{max-width:none;min-height:60px}
`;

let keyboard = null;
let home = null;
let target = null;
let layout = 'lower';
let hideTimer = null;

function eligible(el) {
    if (!el || el.readOnly || el.disabled || el.closest?.('[data-no-kiosk-keyboard]')) {
        return false;
    }

    if (el.tagName === 'TEXTAREA') {
        return true;
    }

    return el.tagName === 'INPUT' && TEXT_TYPES.includes((el.type || 'text').toLowerCase());
}

function isNumeric(el) {
    const mode = (el.getAttribute('inputmode') || '').toLowerCase();

    return el.type === 'number' || el.type === 'tel' || mode === 'numeric' || mode === 'decimal';
}

function emit(el, type) {
    el.dispatchEvent(new Event(type, { bubbles: true }));
}

/*
 * type=number verwirft Zwischenstände wie "12." oder "-", wenn sie per
 * Skript gesetzt werden. Daher die getippte Zeichenfolge merken und nur
 * den gültigen Teil ins Feld schreiben.
 */
const numberDrafts = new WeakMap();

function numberDraft(el) {
    const draft = numberDrafts.get(el);

    return draft && draft.shown === el.value ? draft.raw : el.value;
}

function setNumber(el, raw) {
    el.value = raw.replace(/\.$/, '').replace(/^-$/, '');
    numberDrafts.set(el, { raw, shown: el.value });
    emit(el, 'input');
}

function insertNumber(el, text) {
    const raw = numberDraft(el);

    if ((text === '.' && raw.includes('.')) || (text === '-' && raw !== '')) {
        return;
    }

    setNumber(el, raw + text);
}

function insert(text) {
    const el = target;

    if (!el) {
        return;
    }

    if (el.type === 'number') {
        insertNumber(el, text);
        return;
    }

    if (el.maxLength > 0 && el.value.length >= el.maxLength) {
        return;
    }

    try {
        el.setRangeText(text, el.selectionStart, el.selectionEnd, 'end');
    } catch (e) {
        // email/number kennen keine Auswahl: hinten anhängen
        el.value += text;
    }

    emit(el, 'input');
}

function backspace() {
    const el = target;

    if (!el) {
        return;
    }

    if (el.type === 'number') {
        setNumber(el, numberDraft(el).slice(0, -1));
        return;
    }

    try {
        const start = el.selectionStart;
        const end = el.selectionEnd;

        if (start === null) {
            throw new Error('no selection');
        }

        if (start !== end) {
            el.setRangeText('', start, end, 'end');
        } else if (start > 0) {
            el.setRangeText('', start - 1, start, 'end');
        }
    } catch (e) {
        el.value = el.value.slice(0, -1);
    }

    emit(el, 'input');
}

function enter() {
    const el = target;

    if (!el) {
        return;
    }

    if (el.tagName === 'TEXTAREA') {
        insert('\n');
        return;
    }

    const event = new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', keyCode: 13, bubbles: true, cancelable: true });
    const handled = !el.dispatchEvent(event);

    emit(el, 'change');

    if (!handled && el.form) {
        el.form.requestSubmit();
    }

    el.blur();
    hide();
}

function press(key) {
    switch (key) {
        case '{shift}':
            layout = layout === 'upper' ? 'lower' : 'upper';
            render();
            return;
        case '{sym}':
            layout = 'symbols';
            render();
            return;
        case '{abc}':
            layout = 'lower';
            render();
            return;
        case '{bksp}':
            backspace();
            return;
        case '{space}':
            insert(' ');
            return;
        case '{enter}':
            enter();
            return;
        case '{hide}':
            target?.blur();
            hide();
            return;
        case '{dec}':
            insert(target?.type === 'number' ? '.' : ',');
            return;
        default:
            insert(key);

            // Wie am Handy: nach einem Großbuchstaben wieder klein
            if (layout === 'upper') {
                layout = 'lower';
                render();
            }
    }
}

function ensureElements() {
    if (!document.getElementById('wc-kiosk-style')) {
        const style = document.createElement('style');
        style.id = 'wc-kiosk-style';
        style.textContent = STYLE;
        document.head.appendChild(style);
    }

    if (!keyboard || !keyboard.isConnected) {
        keyboard = document.createElement('div');
        keyboard.className = 'wc-kiosk-kb';
        keyboard.setAttribute('data-kiosk-keyboard', '');

        // Fokus im Eingabefeld lassen, sonst schließt die Tastatur sofort
        keyboard.addEventListener('pointerdown', (event) => {
            event.preventDefault();

            const button = event.target.closest('[data-key]');

            if (button) {
                press(button.dataset.key);
            }
        });

        document.body.appendChild(keyboard);
    }

    if (!home || !home.isConnected) {
        home = document.createElement('button');
        home.type = 'button';
        home.className = 'wc-kiosk-home';
        home.setAttribute('aria-label', 'Startseite');
        home.setAttribute('data-kiosk-home', '');
        home.textContent = '⌂';
        home.addEventListener('click', () => {
            window.location.href = '/';
        });

        document.body.appendChild(home);
    }
}

function render() {
    const numeric = layout === 'numeric';

    keyboard.classList.toggle('wc-numeric', numeric);
    keyboard.replaceChildren(...LAYOUTS[layout].map((row) => {
        const line = document.createElement('div');
        line.className = 'wc-kiosk-row';

        row.forEach((key) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.tabIndex = -1;
            button.className = 'wc-kiosk-key';
            button.dataset.key = key;

            let label = LABELS[key] ?? key;

            if (key === '{dec}') {
                label = target?.type === 'number' ? '.' : ',';
            }

            button.textContent = label;

            if (key === '{space}') {
                button.classList.add('wc-space');
            } else if (key === '{enter}') {
                button.classList.add('wc-enter', 'wc-wide');
            } else if (key.startsWith('{')) {
                button.classList.add('wc-wide');
            }

            if (key === '{shift}' && layout === 'upper') {
                button.classList.add('wc-on');
            }

            line.appendChild(button);
        });

        return line;
    }));
}

function show(el) {
    clearTimeout(hideTimer);
    ensureElements();

    if (target !== el) {
        layout = isNumeric(el) ? 'numeric' : 'lower';
    }

    target = el;
    render();

    keyboard.classList.add('wc-open');
    home.style.display = 'none';

    // Platz schaffen, damit das Feld nicht unter der Tastatur liegt
    document.body.style.paddingBottom = keyboard.offsetHeight + 'px';
    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
}

function hide() {
    target = null;

    if (keyboard) {
        keyboard.classList.remove('wc-open');
    }

    if (home) {
        home.style.display = '';
    }

    document.body.style.paddingBottom = '';
}

if (ACTIVE) {
    document.documentElement.dataset.kiosk = '1';

    document.addEventListener('focusin', (event) => {
        if (eligible(event.target)) {
            show(event.target);
        }
    });

    document.addEventListener('focusout', () => {
        // Fokuswechsel zum nächsten Feld abwarten
        hideTimer = setTimeout(() => {
            if (!eligible(document.activeElement)) {
                hide();
            }
        }, 120);
    });

    const boot = () => ensureElements();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // wire:navigate ersetzt den body
    document.addEventListener('livewire:navigated', boot);
}
