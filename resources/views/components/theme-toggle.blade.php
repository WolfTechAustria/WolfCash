{{--
    Tag/Nacht-Umschalter. Ohne eigene Wahl folgt die Ansicht der
    Hell/Dunkel-Einstellung des Geräts (partials/theme-init). Der Zustand
    steckt in der Klasse "dark" am
    <html>-Element und im Cookie "wolfcash_theme" (der Server rendert
    die nächste Seite damit gleich richtig). Das Verhalten hängt das
    Layout an alle Elemente mit [data-theme-toggle].

    variant="icon"  runder Knopf (Kellner-Kopfzeile, mobile Admin-Leiste)
    variant="menu"  Zeile in der Admin-Sidebar
--}}
@props(['variant' => 'icon'])

@if($variant === 'menu')
    <button
        type="button"
        data-theme-toggle
        aria-label="Tag/Nacht-Ansicht umschalten"
        {{ $attributes->merge(['class' => 'flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-dim transition hover:bg-surface-2 hover:text-fg']) }}
    >
        <span class="w-4.5 shrink-0 text-center" data-theme-toggle-icon>🌙</span>
        <span data-theme-toggle-label>Nachtansicht</span>
    </button>
@else
    <button
        type="button"
        data-theme-toggle
        aria-label="Tag/Nacht-Ansicht umschalten"
        {{ $attributes->merge(['class' => 'flex h-8 w-8 items-center justify-center rounded-full border border-line text-dim transition hover:border-accent hover:text-accent']) }}
    >
        <span data-theme-toggle-icon>🌙</span>
    </button>
@endif
