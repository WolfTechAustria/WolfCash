<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt->label() }} {{ $register->register_id }} / {{ $receipt->receipt_number }}</title>
    <style>
        body { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 13px; color: #111; margin: 24px; }
        .slip { width: 320px; margin: 0 auto; }
        h1 { font-size: 18px; text-align: center; margin: 0 0 4px; }
        .center { text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td { padding: 2px 0; vertical-align: top; }
        td.r { text-align: right; }
        hr { border: 0; border-top: 1px dashed #999; margin: 10px 0; }
        .code { word-break: break-all; font-size: 10px; color: #444; margin-top: 8px; }
        .warn { font-weight: bold; text-align: center; margin-top: 6px; }
        .actions { text-align: center; margin-top: 18px; }
        @media print { .actions { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
<div class="slip">
    <h1>{{ $receipt->label() }}</h1>
    <div class="center">{{ $club->name }}</div>
    @if(filled($club->address))
        <div class="center">{!! nl2br(e($club->address)) !!}</div>
    @endif
    @if(filled($club->vat_id))
        <div class="center">UID: {{ $club->vat_id }}</div>
    @endif
    <hr>
    <table>
        <tr><td>Kasse</td><td class="r">{{ $register->register_id }}</td></tr>
        <tr><td>Beleg-Nr.</td><td class="r">{{ $receipt->receipt_number }}</td></tr>
        <tr><td>Datum</td><td class="r">{{ $receipt->signed_at->setTimezone(config('rksv.timezone'))->format('d.m.Y H:i:s') }}</td></tr>
        @if($receipt->stornoOf)
            <tr><td>Storno zu Beleg-Nr.</td><td class="r">{{ $receipt->stornoOf->receipt_number }}</td></tr>
        @endif
    </table>
    <hr>
    <table>
        @foreach([
            'Normal (20 %)' => $receipt->amount_normal,
            'Ermäßigt 1 (10 %)' => $receipt->amount_reduced_1,
            'Ermäßigt 2 (13 %)' => $receipt->amount_reduced_2,
            'Null (0 %)' => $receipt->amount_zero,
            'Besonders' => $receipt->amount_special,
        ] as $label => $value)
            @if((float) $value != 0.0)
                <tr><td>{{ $label }}</td><td class="r">{{ number_format((float) $value, 2, ',', '.') }} EUR</td></tr>
            @endif
        @endforeach
        <tr><td><strong>Gesamt</strong></td><td class="r"><strong>{{ number_format($receipt->total(), 2, ',', '.') }} EUR</strong></td></tr>
    </table>
    <hr>
    <div class="center"><x-rksv-qr :content="$receipt->machineCode()" :size="200" /></div>
    @if($receipt->signature_failed)
        <div class="warn">{{ \App\Services\Rksv\RksvService::FAILED_SIGNATURE }}</div>
    @endif
    <div class="code">{{ $receipt->machineCode() }}</div>
    <div class="actions"><button type="button" onclick="window.print()">Drucken</button></div>
</div>
</body>
</html>
