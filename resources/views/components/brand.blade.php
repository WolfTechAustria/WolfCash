{{--
    Name der Installation mit „WolfCash“ als Produktzusatz
    (App\Support\Branding). Ohne eigenen Namen nur „WolfCash“.

    size="sm"  Kellner-Kopfzeile, Selbstbestellung
    size="md"  Admin-Sidebar
    size="lg"  Anmeldung, Passwort vergessen/festlegen (zentriert, mit Vereinslogo)
--}}
@props(['size' => 'md', 'href' => null])

@use('App\Support\Branding')

@php
    $name = Branding::name();
    $custom = Branding::hasCustomName();

    $dot = match ($size) {
        'sm' => 'h-2 w-2',
        'lg' => 'h-3 w-3',
        default => 'h-2.5 w-2.5',
    };

    $text = match ($size) {
        'sm' => 'text-base',
        'lg' => 'text-2xl',
        default => 'text-lg',
    };

    $tag = $href ? 'a' : 'div';
@endphp

@if($size === 'lg')
    <{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class('flex flex-col items-center gap-2 text-center') }}>
        @if($logoUrl = \App\Support\StartLogo::url())
            <img src="{{ $logoUrl }}" alt="Logo {{ $name }}" class="mb-2 max-h-40 w-auto max-w-[16rem] object-contain">
        @else
            <span class="inline-block {{ $dot }} rounded-full bg-accent"></span>
        @endif
        <span class="font-display {{ $text }} font-semibold tracking-tight text-fg">{{ $name }}</span>
        @if($custom)
            <span class="text-xs font-medium uppercase tracking-widest text-dim">{{ Branding::PRODUCT }}</span>
        @endif
    </{{ $tag }}>
@else
    <{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class('flex min-w-0 items-center gap-2') }}>
        <span class="inline-block {{ $dot }} shrink-0 rounded-full bg-accent"></span>
        {{-- Produktname klein darunter, damit lange Betriebsnamen auf dem Handy Platz haben. --}}
        <span class="flex min-w-0 flex-col">
            <span class="truncate font-display {{ $text }} font-semibold leading-tight tracking-tight text-fg">{{ $name }}</span>
            @if($custom)
                <span class="text-[9px] font-medium uppercase leading-none tracking-widest text-dim">{{ Branding::PRODUCT }}</span>
            @endif
        </span>
        {{ $slot }}
    </{{ $tag }}>
@endif
