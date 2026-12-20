<!doctype html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#17140f">
    @include('partials.upgrade-insecure-requests')
    <title>Abholung · {{ \App\Support\Branding::title() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen cursor-none select-none overflow-hidden bg-ink font-sans text-fg antialiased">
    {{ $slot }}
    @livewireScripts
</body>
</html>
