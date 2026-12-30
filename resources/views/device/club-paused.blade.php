<!doctype html>
<html lang="de" class="{{ request()->cookie('wolfcash_theme', 'dark') === 'light' ? '' : 'dark' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('partials.theme-init')
    @include('partials.upgrade-insecure-requests')

    <title>WolfCash · Kasse gesperrt</title>

    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-ink font-sans text-fg antialiased">

{{-- Vereins-Login, während ein anderer Verein kassiert (EnsureFloorDevice) --}}
<main class="flex min-h-screen flex-col items-center justify-center gap-2 p-8 text-center">
    <h1 class="font-display text-xl font-semibold">
        Heute kassiert {{ \App\Models\Club::active()->pluck('name')->implode(', ') }}
    </h1>
    <p class="mt-1 max-w-md text-dim">
        {{ $club->name }} ist gerade pausiert. Kasse und Küchenmonitor sind deshalb mit deiner Anmeldung gesperrt.
    </p>

    <a
        href="{{ route('dashboard') }}"
        class="mt-5 rounded-lg bg-accent px-5 py-2 text-sm font-semibold text-accent-ink transition hover:bg-accent-strong"
    >
        Zur Übersicht
    </a>
</main>

</body>
</html>
