@php
    $lightTheme = request()->cookie('wolfcash_theme', 'dark') === 'light';

    /*
     * In der Mobile-App (Session über Geräte-Freigabe, kein Web-Login)
     * gibt es kein Backoffice zum Zurückkehren und kein Zoomen.
     */
    $inMobileApp = request()->hasSession() && request()->session()->has('mobile_device_id');

    /*
     * Menüpunkt „Tap to Pay“ (Status, Aktivierung, Anleitung). Am iPhone
     * immer; unter Android erst, wenn die App meldet, dass das Gerät es
     * kann (Android 11, NFC, App-Version mit SumUp-SDK).
     */
    $tapToPayPlatform = $inMobileApp && \App\Models\Setting::cardPaymentEnabled()
        ? \App\Models\Device::query()->whereKey(request()->session()->get('mobile_device_id'))->value('platform')
        : null;
@endphp
<!doctype html>
<html lang="de" class="{{ $lightTheme ? '' : 'dark' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover{{ $inMobileApp ? ', maximum-scale=1, user-scalable=no' : '' }}">
    <meta name="theme-color" content="{{ $lightTheme ? '#faf7f0' : '#17140f' }}">
    @include('partials.theme-init')
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @include('partials.upgrade-insecure-requests')

    <title>{{ \App\Support\Branding::title() }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    class="min-h-screen bg-ink font-sans text-fg antialiased"
    @if(request()->routeIs(['pos.*', 'production.*'])) data-connection-monitor @endif
>

@php
    /*
     * Betriebsseiten ohne Seitennavigation: Kassen, Küchenmonitor
     * und dessen Artikelseite.
     */
    $isFloor = request()->routeIs(['pos.*', 'production.*']);

    /*
     * Sidebar-Navigation für den Backoffice-Bereich, gruppiert
     * nach Themenblock. "Einstellungen" ist bewusst nicht Teil
     * dieser Liste — sie sitzt fix unten links im Sidebar-Fuß.
     * Gruppen mit 'footer' stehen dort im Menü statt in der Leiste.
     */
    $navGroups = [
        [
            'items' => [
                ['route' => 'admin.dashboard', 'label' => 'Übersicht', 'icon' => 'home'],
            ],
        ],
        [
            'title' => 'Speisekarte',
            'items' => [
                ['route' => 'admin.products', 'label' => 'Produkte', 'icon' => 'shopping-bag', 'clubAdmin' => true],
                ['route' => 'admin.product-categories', 'label' => 'Kategorien', 'icon' => 'list-bullet', 'clubAdmin' => true],
                ['route' => 'admin.product-groups', 'label' => 'Produktgruppen', 'icon' => 'queue-list', 'clubAdmin' => true],
                ['route' => 'admin.price-promotions', 'label' => 'Preisaktionen', 'icon' => 'tag', 'clubAdmin' => true, 'feature' => 'price_promotions'],
            ],
        ],
        [
            'title' => 'Betrieb',
            'items' => [
                ['route' => 'admin.orders', 'label' => 'Bestellungen', 'icon' => 'clipboard-document-list'],
                ['route' => 'admin.cancellations', 'label' => 'Stornos', 'icon' => 'receipt-refund'],
                ['route' => 'admin.cash-counts', 'label' => 'Kassensturz', 'icon' => 'banknotes', 'feature' => 'cash_counts'],
                ['route' => 'admin.helpers', 'label' => 'Helfer', 'icon' => 'user-group', 'clubAdmin' => true, 'feature' => 'helpers'],
                ['route' => 'admin.training', 'label' => 'Trainingsmodus', 'icon' => 'academic-cap'],
                ['route' => 'admin.messages', 'label' => 'Nachrichten', 'icon' => 'chat-bubble-left-right'],
                ['route' => 'admin.print-jobs', 'label' => 'Druckjobs', 'icon' => 'inbox-stack'],
            ],
        ],
        [
            'title' => 'Auswertungen',
            'items' => [
                ['route' => 'admin.daily-summary', 'label' => 'Tagesübersicht', 'icon' => 'chart-pie'],
                ['route' => 'admin.daily-closings', 'label' => 'Tagesabschlüsse', 'icon' => 'clipboard-document-check'],
                ['route' => 'admin.waiter-reports', 'label' => 'Kellner-Endauswertung', 'icon' => 'users'],
                ['route' => 'admin.events', 'label' => 'Veranstaltungen', 'icon' => 'calendar-days', 'feature' => 'events'],
                ['route' => 'admin.product-reports', 'label' => 'Verkaufsstatistik', 'icon' => 'chart-bar'],
                ['route' => 'admin.accounting-export', 'label' => 'Buchhaltungs-Export', 'icon' => 'arrow-down-tray', 'clubAdmin' => true, 'feature' => 'accounting'],
            ],
        ],
        [
            'title' => 'Ausstattung',
            'items' => [
                ['route' => 'admin.tables', 'label' => 'Tische', 'icon' => 'building-storefront', 'admin' => true],
                ['route' => 'admin.devices', 'label' => 'Geräte', 'icon' => 'device-tablet', 'clubAdmin' => true],
                ['route' => 'admin.printers', 'label' => 'Drucker', 'icon' => 'printer', 'admin' => true],
                ['route' => 'admin.production-stations', 'label' => 'Arbeitsplätze', 'icon' => 'building-office', 'admin' => true],
                ['route' => 'admin.card-readers', 'label' => 'Kartenterminals', 'icon' => 'credit-card', 'clubAdmin' => true, 'feature' => 'card_payment'],
            ],
        ],
        [
            'title' => 'Verwaltung',
            'footer' => true,
            'items' => [
                ['route' => 'admin.clubs', 'label' => 'Vereine', 'icon' => 'flag', 'clubAdmin' => true],
                ['route' => 'admin.rksv', 'label' => 'RKSV', 'icon' => 'shield-check', 'clubAdmin' => true, 'feature' => 'rksv'],
                ['route' => 'admin.users', 'label' => 'Benutzer', 'icon' => 'users', 'admin' => true],
                ['route' => 'admin.activity-log', 'label' => 'Protokoll', 'icon' => 'document-text', 'admin' => true],
                ['route' => 'admin.backups', 'label' => 'Datensicherung', 'icon' => 'circle-stack', 'admin' => true],
                ['route' => 'admin.updates', 'label' => 'Updates', 'icon' => 'arrow-path', 'admin' => true],
            ],
        ],
        [
            'title' => 'Hilfe',
            'items' => [
                ['route' => 'admin.manual', 'label' => 'Anleitung', 'icon' => 'book-open'],
            ],
        ],
        [
            'title' => 'Gefahrenzone',
            'items' => [
                ['route' => 'admin.system-reset', 'label' => auth()->user()?->isClubAdmin() ? 'Vereinsdaten zurücksetzen' : 'System zurücksetzen', 'icon' => 'exclamation-triangle', 'danger' => true, 'clubAdmin' => true],
            ],
        ],
    ];

    /*
     * Mitarbeiter sehen nur die Betriebsseiten ('admin' => true ist
     * Konfiguration). Leere Gruppen entfallen.
     */
    $isAdmin = auth()->user()?->isAdmin() ?? false;

    // Vereins-Admins: zusätzlich Vereinsdaten und SumUp ihres Vereins
    $isAnyAdmin = auth()->user()?->isAnyAdmin() ?? false;

    $navGroups = collect($navGroups)
        ->map(function (array $group) use ($isAdmin, $isAnyAdmin) {
            $group['items'] = array_values(array_filter(
                $group['items'],
                fn (array $link) => (isset($link['feature']) ? \App\Support\Features::enabled($link['feature']) : true)
                    && (($link['clubAdmin'] ?? false)
                        ? $isAnyAdmin
                        : ($isAdmin || ! ($link['admin'] ?? false)))
            ));

            return $group;
        })
        ->filter(fn (array $group) => $group['items'] !== [])
        ->values();

    [$settingsGroups, $navGroups] = $navGroups->partition(fn (array $group) => $group['footer'] ?? false);

    $settingsActive = request()->routeIs(
        'admin.settings',
        ...$settingsGroups->pluck('items')->flatten(1)->pluck('route'),
    );
@endphp

@if($isFloor)

    {{-- Schlanke Kopfzeile: maximaler Platz fürs Arbeiten am Tisch/Tresen --}}
    <header class="sticky top-0 z-40 flex items-center justify-between border-b border-line/70 bg-ink/95 px-4 py-2.5 backdrop-blur">
        {{-- Zeigt, mit welcher Kasse (Betrieb) das Gerät verbunden ist. --}}
        <x-brand size="sm" :href="route('pos.index')" class="mr-3">
            @if(\App\Support\LocalNetwork::isLocalRequest())
                <span
                    class="shrink-0 rounded-full border border-free/40 px-2 py-0.5 text-[10px] font-medium text-free"
                    title="Verbunden über das lokale Netz"
                >
                    Lokal
                </span>
            @endif
            @if($operatingClub = \App\Models\Club::single())
                <span
                    class="max-w-32 shrink-0 truncate rounded-full border border-line px-2 py-0.5 text-[10px] font-medium text-dim"
                    title="Heute kassiert {{ $operatingClub->name }}"
                >{{ $operatingClub->label() }}</span>
            @endif
        </x-brand>

        <div class="flex shrink-0 items-center gap-2">
            <x-theme-toggle />

            @if($inMobileApp)
                {{--
                    Öffnet den QR-Scanner der App. Gewechselt wird erst nach
                    Scan eines Einrichtungscodes (nur unter Admin → Geräte
                    sichtbar) und Bestätigung in der App.
                --}}
                <flux:dropdown position="bottom" align="end">
                    <button
                        type="button"
                        aria-label="Weitere Optionen"
                        class="rounded-full border border-line p-1.5 text-dim transition hover:border-accent hover:text-accent"
                    >
                        <flux:icon.ellipsis-vertical class="size-4" />
                    </button>

                    <flux:menu>
                        {{-- onclick statt x-on:click: die Kopfzeile liegt außerhalb jedes Alpine-x-data, Alpine würde den Handler ignorieren. --}}
                        <flux:menu.item
                            icon="qr-code"
                            onclick="window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'OPEN_SERVER_SETUP' }))"
                        >
                            Kassensystem wechseln
                        </flux:menu.item>

                        @if($tapToPayPlatform === 'ios')
                            <flux:menu.item
                                icon="device-phone-mobile"
                                onclick="window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'OPEN_TAP_TO_PAY' }))"
                            >
                                Tap to Pay
                            </flux:menu.item>
                        @elseif($tapToPayPlatform === 'android')
                            <flux:menu.item
                                icon="device-phone-mobile"
                                data-tap-to-pay-menu
                                style="display: none"
                                onclick="window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'OPEN_TAP_TO_PAY' }))"
                            >
                                Tap to Pay
                            </flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            @endif

            @unless($inMobileApp)
                <a
                    href="{{ route('dashboard') }}"
                    class="rounded-full border border-line px-3 py-1.5 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                >
                    Verlassen
                </a>
            @endunless
        </div>
    </header>

    @if(\App\Support\Training::active())
        <div class="bg-amber-500 px-4 py-2 text-center text-sm font-bold text-black" role="status">
            TRAININGSMODUS – Buchungen zählen nicht, Bons sind als Training gekennzeichnet, keine Kartenzahlung.
        </div>
    @endif

    <main>
        {{ $slot }}
    </main>

    {{-- Hinweis bei zu viel Bargeld (Einstellungen → Abschöpfen) --}}
    @if(request()->routeIs('pos.*') && \App\Models\Setting::cashSkimLimit() > 0)
        <livewire:floor.cash-skim-reminder />
    @endif

    {{-- Nachrichten aus der Adminoberfläche (Admin → Nachrichten) --}}
    <livewire:floor.staff-messages
        :area="request()->routeIs('production.*') ? \App\Models\StaffMessage::AREA_KITCHEN : \App\Models\StaffMessage::AREA_SERVICE"
    />

@else

    {{-- Backoffice: Sidebar links, Einstellungen unten links (Starterkit-Layout) --}}
    <div x-data="{ sidebarOpen: false }" class="lg:flex lg:min-h-screen">

        {{-- Mobile Topbar --}}
        <div class="sticky top-0 z-40 flex items-center justify-between border-b border-line/70 bg-surface/90 px-4 py-3 backdrop-blur lg:hidden">
            <x-brand :href="route('dashboard')" class="mr-3" />

            <div class="flex items-center gap-1">
                <x-theme-toggle />

                <button @click="sidebarOpen = true" class="rounded-lg p-2 text-dim hover:text-fg" aria-label="Menü öffnen">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobiler Hintergrund --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-40 bg-black/60 lg:hidden"
            @click="sidebarOpen = false"
        ></div>

        {{-- Sidebar --}}
        {{--
            Bewusst per Klassen-Transform statt x-show gesteuert: Alpines
            x-show setzt ein inline "display:none", das jede responsive
            Tailwind-Klasse (z. B. lg:flex) übersticht und die Sidebar auf
            großen Bildschirmen unsichtbar machen würde, bis einmal manuell
            getoggelt wurde. Reine Klassen lassen sich per lg:-Variante
            zuverlässig überschreiben.
        --}}
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-line/70 bg-surface transition-transform duration-200 lg:sticky lg:top-0 lg:z-0 lg:h-screen lg:translate-x-0 lg:transition-none"
        >
            <div class="flex shrink-0 items-center justify-between px-5 py-4">
                <x-brand :href="route('dashboard')" class="mr-3" />

                <button @click="sidebarOpen = false" class="text-dim lg:hidden" aria-label="Menü schließen">
                    <flux:icon.x-mark class="size-5" />
                </button>
            </div>

            {{-- Mehrere Vereine: wer gerade kassiert --}}
            @if(\App\Models\Club::isMulti())
                @php($operatingClub = \App\Models\Club::single())
                <a
                    @if($isAnyAdmin) href="{{ route('admin.clubs') }}" @endif
                    class="mx-3 mb-2 flex shrink-0 items-center gap-2 rounded-lg border border-line px-3 py-2 text-xs text-dim {{ $isAnyAdmin ? 'transition hover:border-accent hover:text-accent' : '' }}"
                >
                    <span class="size-2.5 shrink-0 rounded-full bg-accent" @if($operatingClub?->color) style="background-color: {{ $operatingClub->color }}" @endif></span>
                    <span class="truncate">Kassiert: <strong class="text-fg">{{ $operatingClub?->label() ?? \App\Models\Club::active()->map->label()->implode(', ') }}</strong></span>
                </a>
            @endif

            <nav class="min-h-0 flex-1 overflow-y-auto px-3 pb-4">
                @foreach($navGroups as $group)

                    @if(! $loop->first)
                        <flux:separator class="my-3" />
                    @endif

                    @if(isset($group['title']))
                        <p class="mb-1 mt-2 px-3 text-xs font-semibold uppercase tracking-wide text-dim">
                            {{ $group['title'] }}
                        </p>
                    @endif

                    @foreach($group['items'] as $link)
                        <a
                            href="{{ route($link['route']) }}"
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition
                                {{ ($link['danger'] ?? false)
                                    ? (request()->routeIs($link['route']) ? 'bg-occupied/15 text-occupied' : 'text-occupied/80 hover:bg-occupied/10 hover:text-occupied')
                                    : (request()->routeIs($link['route']) ? 'bg-accent text-accent-ink' : 'text-dim hover:bg-surface-2 hover:text-fg') }}"
                        >
                            <flux:icon :icon="$link['icon']" class="size-4.5 shrink-0" />
                            {{ $link['label'] }}
                        </a>
                    @endforeach

                @endforeach
            </nav>

            {{-- Fuß: Tag/Nacht, Einstellungen und Ausloggen unten links --}}
            <div class="shrink-0 space-y-1 border-t border-line/70 p-3">
                <x-theme-toggle variant="menu" />
                <flux:dropdown position="top" align="start" class="w-full">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition
                            {{ $settingsActive ? 'bg-accent text-accent-ink' : 'text-dim hover:bg-surface-2 hover:text-fg' }}"
                    >
                        <flux:icon.cog-6-tooth class="size-4.5 shrink-0" />
                        Einstellungen
                    </button>

                    <flux:menu>
                        @if($isAdmin)
                            <flux:menu.item href="{{ route('admin.settings') }}" icon="cog-6-tooth">
                                Allgemeine Einstellungen
                            </flux:menu.item>
                            <flux:menu.separator />
                        @endif
                        @foreach($settingsGroups as $group)
                            <flux:menu.heading>{{ $group['title'] }}</flux:menu.heading>
                            @foreach($group['items'] as $link)
                                <flux:menu.item :href="route($link['route'])" :icon="$link['icon']">
                                    {{ $link['label'] }}
                                </flux:menu.item>
                            @endforeach
                            <flux:menu.separator />
                        @endforeach
                        <flux:menu.item href="{{ route('pos.index') }}" icon="shopping-cart">
                            Kasse öffnen
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        title="Angemeldet als {{ auth()->user()?->name }}"
                        class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-dim transition hover:bg-surface-2 hover:text-fg"
                    >
                        <flux:icon.arrow-right-start-on-rectangle class="size-4.5 shrink-0" />
                        Ausloggen
                    </button>
                </form>
            </div>
        </aside>

        <main class="min-w-0 flex-1 px-4 py-6 sm:px-6 lg:px-8">
            {{ $slot }}
        </main>

    </div>

@endif

@livewireScripts
@fluxScripts

{{-- Tag/Nacht-Umschaltung für alle [data-theme-toggle] (siehe x-theme-toggle) --}}
@if($tapToPayPlatform === 'android')
    <script>
        (function () {
            const KEY = 'wolfcash_tap_to_pay_supported';

            const show = () => {
                let supported = false;

                try {
                    supported = localStorage.getItem(KEY) === '1';
                } catch {
                    // Ohne Speicher bleibt der Menüpunkt ausgeblendet.
                }

                document.querySelectorAll('[data-tap-to-pay-menu]').forEach((item) => {
                    item.style.display = supported ? '' : 'none';
                });
            };

            show();

            if (window.wolfcashTapToPayMenu) {
                return;
            }
            window.wolfcashTapToPayMenu = true;

            document.addEventListener('livewire:navigated', show);

            // Antwort der App auf TAP_TO_PAY_STATUS_REQUEST (hier und beim Abrechnen).
            window.addEventListener('wolfcash-native-message', ({ detail }) => {
                if (detail?.type !== 'TAP_TO_PAY_STATUS' || typeof detail.supported !== 'boolean') {
                    return;
                }

                try {
                    localStorage.setItem(KEY, detail.supported ? '1' : '0');
                } catch {
                    return;
                }

                show();
            });

            // Noch nicht als geeignet bekannt: einmal je Seitenaufruf nachfragen.
            let known = false;

            try {
                known = localStorage.getItem(KEY) === '1';
            } catch {
                // Ohne Speicher fragt die Kasse jedes Mal.
            }

            if (! known) {
                window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'TAP_TO_PAY_STATUS_REQUEST' }));
            }
        })();
    </script>
@endif

<script>
    (function () {
        // Nur einmal registrieren – ein doppelter Klick-Handler würde
        // zweimal umschalten und damit gar nichts ändern.
        if (window.wolfcashThemeToggle) {
            return;
        }
        window.wolfcashThemeToggle = true;

        const root = document.documentElement;
        const themeColor = document.querySelector('meta[name="theme-color"]');
        const prefersLight = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;

        const isDark = () => root.classList.contains('dark');
        // Hell/Dunkel-Einstellung des Geräts (ohne Angabe: Nacht wie bisher).
        const deviceDark = () => ! (prefersLight && prefersLight.matches);
        // Eigene Wahl im Cookie – ohne Cookie folgt die Ansicht dem Gerät.
        const chosen = () => (document.cookie.match(/(?:^|;\s*)wolfcash_theme=(light|dark)(?:;|$)/) || [])[1] || null;

        function sync() {
            const dark = isDark();
            const auto = chosen() === null;

            document.querySelectorAll('[data-theme-toggle-icon]').forEach((el) => {
                el.textContent = dark ? '🌙' : '☀️';
            });
            document.querySelectorAll('[data-theme-toggle-label]').forEach((el) => {
                el.textContent = dark ? 'Nachtansicht' : 'Tagansicht';
            });
            document.querySelectorAll('[data-theme-toggle]').forEach((el) => {
                el.setAttribute('aria-pressed', dark ? 'false' : 'true');
                el.title = (dark ? 'Zur Tagansicht wechseln' : 'Zur Nachtansicht wechseln')
                    + (auto ? ' (derzeit wie am Gerät eingestellt)' : '');
            });
            themeColor?.setAttribute('content', dark ? '#17140f' : '#faf7f0');
        }

        document.addEventListener('click', (event) => {
            if (! event.target.closest('[data-theme-toggle]')) {
                return;
            }

            root.classList.toggle('dark');

            // Entspricht die Wahl wieder der Geräteeinstellung, folgt die
            // Ansicht ab jetzt wieder dem Gerät (Cookie löschen).
            document.cookie = isDark() === deviceDark()
                ? 'wolfcash_theme=; max-age=0; path=/; SameSite=Lax'
                : 'wolfcash_theme=' + (isDark() ? 'dark' : 'light')
                    + '; max-age=' + (60 * 60 * 24 * 365) + '; path=/; SameSite=Lax';
            sync();
        });

        // Gerät schaltet um (z. B. automatisch abends): mitgehen, solange
        // keine eigene Wahl getroffen wurde.
        prefersLight?.addEventListener?.('change', () => {
            if (chosen() === null) {
                root.classList.toggle('dark', deviceDark());
                sync();
            }
        });

        sync();
    })();
</script>

{{--
    Geräteprüfung der Kassenoberflächen läuft serverseitig
    (EnsureFloorDevice); nicht freigegebene Browser sehen die
    Freigabe-Seite resources/views/device/gate.blade.php.
    Wird ein Gerät während der Arbeit gesperrt, weist der Server den
    nächsten Livewire-Klick mit 423 ab: neu laden zeigt die Sperrseite.
--}}
@if($isFloor)
    <script>
        (function () {
            const register = () => Livewire.hook('request', ({ fail }) => {
                fail(({ status, preventDefault }) => {
                    if (status === {{ \App\Http\Middleware\EnsureFloorDevice::LIVEWIRE_STATUS }}) {
                        preventDefault();
                        location.reload();
                    }
                });
            });

            window.Livewire?.hook
                ? register()
                : document.addEventListener('livewire:init', register);
        })();
    </script>
@endif
</body>
</html>
