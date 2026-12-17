<!doctype html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    <meta
        name="theme-color"
        content="#17140f"
    >

    @include('partials.upgrade-insecure-requests')

    <title>{{ \App\Support\Branding::title('Bestellung') }}</title>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

    @livewireStyles
</head>

<body class="min-h-screen bg-ink font-sans text-fg antialiased">

{{-- Gleiche schlanke Kopfzeile wie bei den Kellnern. --}}
<header
    class="sticky top-0 z-40 border-b border-line/70 bg-ink/95 backdrop-blur"
>
    <div
        class="mx-auto flex max-w-3xl items-center justify-between px-4 py-2.5"
    >
        <x-brand size="sm" class="mr-3" />
    </div>
</header>

<main>
    {{ $slot }}
</main>

@livewireScripts

</body>
</html>
