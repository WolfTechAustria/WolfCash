@php
    // Wartungsmodus = Update läuft (wolfcash-deploy). Bewusst ohne Vite-
    // Assets: public/build wird während des Updates neu gebaut.
    $updating = app()->isDownForMaintenance();
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="color-scheme" content="dark light">
    <title>{{ $updating ? 'Update wird installiert' : 'Kurz nicht erreichbar' }}</title>
    <style>
        html, body { height: 100%; margin: 0; }
        body {
            display: flex; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #0f1115; color: #e8eaed;
        }
        .card {
            width: 100%; max-width: 380px; padding: 24px; box-sizing: border-box; text-align: center;
            border: 1px solid #2a2f37; border-radius: 16px; background: #171a20;
        }
        .spinner {
            width: 48px; height: 48px; margin: 0 auto 20px; box-sizing: border-box;
            border: 4px solid #2a2f37; border-top-color: #f5b301; border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        h1 { margin: 0; font-size: 18px; font-weight: 600; }
        p { margin: 8px 0 0; font-size: 14px; color: #9aa0a6; line-height: 1.45; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-color-scheme: light) {
            body { background: #f4f5f7; color: #1f2328; }
            .card { background: #fff; border-color: #dfe2e6; }
            .spinner { border-color: #dfe2e6; border-top-color: #d99a00; }
            p { color: #5f6368; }
        }
    </style>
</head>
<body>
<div class="card" role="alert" aria-live="polite">
    <div class="spinner"></div>
    <h1>{{ $updating ? 'Update wird installiert …' : 'Kurz nicht erreichbar …' }}</h1>
    <p>
        @if($updating)
            WolfCash wird aktualisiert. Das dauert meist ein bis zwei Minuten –
            die Seite lädt automatisch neu, sobald es weitergeht.
        @else
            Die Seite lädt automatisch neu, sobald die Kasse wieder antwortet.
        @endif
    </p>
</div>
<script>
    // Alle 5 s neu versuchen; im Wartungsmodus kommt wieder diese Seite.
    setTimeout(function () { window.location.reload(); }, 5000);
</script>
</body>
</html>
