@php($heading = ($invitation ?? false) ? 'Willkommen! Lege dein Passwort fest' : 'Neues Passwort festlegen')
<!doctype html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17140f">
    @include('partials.upgrade-insecure-requests')
    <title>{{ \App\Support\Branding::title($heading) }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen items-center justify-center bg-ink px-4 font-sans text-fg antialiased">

<div class="w-full max-w-sm">

    <div class="mb-8 flex flex-col items-center gap-2 text-center">
        <x-brand size="lg" />
        <p class="text-sm text-dim">{{ $heading }}</p>
    </div>

    <div class="rounded-2xl border border-line bg-surface p-6">
        <livewire:auth.reset-password :token="$token" :invitation="$invitation ?? false" />
    </div>

</div>

@livewireScripts
</body>
</html>
