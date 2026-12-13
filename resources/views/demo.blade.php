<!doctype html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17140f">
    <meta name="robots" content="noindex">
    @include('partials.upgrade-insecure-requests')
    <title>{{ \App\Support\Branding::title('Demo') }}</title>

    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-ink px-4 py-10 font-sans text-fg antialiased">

<main class="w-full max-w-sm text-center">

    <div class="mb-6 flex flex-col items-center gap-2">
        <x-brand size="lg" />
        <p class="text-sm text-dim">Demo-Kassensystem</p>
    </div>

    <div class="rounded-2xl border border-line bg-surface p-6">
        <div class="mx-auto w-fit rounded-xl bg-white p-2">
            {!! $qr !!}
        </div>

        <ol class="mt-5 list-decimal space-y-2 pl-5 text-left text-sm">
            <li>WolfCash-App öffnen und „QR-Code scannen“ wählen.</li>
            <li>Diesen QR-Code scannen und die Verbindung bestätigen.</li>
            <li>Das Gerät wird automatisch freigegeben, danach öffnet sich die Kasse.</li>
        </ol>

        <p class="mt-4 text-xs text-dim">
            Demo-System ohne echte Daten. Kartenzahlungen sind hier deaktiviert, Barzahlungen funktionieren.
        </p>
    </div>

</main>

</body>
</html>
