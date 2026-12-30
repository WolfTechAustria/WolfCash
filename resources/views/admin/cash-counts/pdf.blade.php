@php
    $eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
    $counts = $count->denominations ?? [];
@endphp
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Kassensturz {{ $count->holder_name }}</title>
    <style>
        @page { margin: 18mm 15mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1b1a17; }
        h1 { margin: 0; font-size: 17pt; }
        h2 { margin: 18px 0 6px; font-size: 11.5pt; }
        .muted { color: #6b675e; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #e3e0d8; text-align: left; }
        th { font-size: 8pt; text-transform: uppercase; color: #6b675e; border-bottom: 1px solid #b9b5ab; }
        .num { text-align: right; }
        .total td { font-weight: bold; border-top: 1px solid #b9b5ab; }
        .diff { font-size: 13pt; font-weight: bold; }
        .signatures { margin-top: 50px; width: 100%; }
        .signatures td { border: none; width: 50%; padding: 0 12px; vertical-align: bottom; }
        .line { border-top: 1px solid #1b1a17; padding-top: 4px; margin-top: 40px; }
    </style>
</head>
<body>
    <h1>Kassensturz</h1>
    <p class="muted">
        {{ $count->holder_name }} · Geschäftstag {{ $count->business_date->format('d.m.Y') }}<br>
        Zeitraum bis {{ $count->counted_at?->format('d.m.Y H:i') }} Uhr
        @if($count->countedByUser) · gezählt von {{ $count->countedByUser->name }} @endif
    </p>

    <h2>Zählung nach Stückelung</h2>
    <table>
        <thead>
            <tr>
                <th>Schein / Münze</th>
                <th class="num">Anzahl</th>
                <th class="num">Betrag</th>
            </tr>
        </thead>
        <tbody>
            @foreach(\App\Models\CashCount::DENOMINATIONS as $value)
                @php $quantity = (int) ($counts[$value] ?? $counts[(string) $value] ?? 0); @endphp
                @if($quantity > 0)
                    <tr>
                        <td>{{ \App\Models\CashCount::denominationLabel($value) }}</td>
                        <td class="num">{{ $quantity }}</td>
                        <td class="num">{{ $eur($quantity * $value / 100) }}</td>
                    </tr>
                @endif
            @endforeach
            <tr class="total">
                <td colspan="2">Ist (gezählt)</td>
                <td class="num">{{ $eur($count->counted_amount) }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Abgleich</h2>
    <table>
        <tbody>
            <tr><td>Wechselgeld</td><td class="num">{{ $eur($count->opening_float) }}</td></tr>
            <tr><td>Barzahlungen laut System (inkl. Pfand, abzüglich Pfand-Auszahlungen)</td><td class="num">{{ $eur($count->cash_sales) }}</td></tr>
            @foreach($count->skims as $skim)
                <tr><td>Abgeschöpft {{ $skim->created_at->format('H:i') }} Uhr @if($skim->createdByUser)({{ $skim->createdByUser->name }})@endif</td><td class="num">−{{ $eur($skim->amount) }}</td></tr>
            @endforeach
            <tr class="total"><td>Soll</td><td class="num">{{ $eur($count->expected_amount) }}</td></tr>
            <tr><td>Ist</td><td class="num">{{ $eur($count->counted_amount) }}</td></tr>
            <tr><td class="diff">Differenz</td><td class="num diff">{{ $eur($count->difference) }}</td></tr>
        </tbody>
    </table>

    @if($count->note)
        <p><strong>Notiz:</strong> {{ $count->note }}</p>
    @endif

    <table class="signatures">
        <tr>
            <td><div class="line">Kellner / Kassa</div></td>
            <td><div class="line">Kassier</div></td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 30px; font-size: 8pt;">Erstellt am {{ $generatedAt->format('d.m.Y H:i') }} · WolfCash</p>
</body>
</html>
