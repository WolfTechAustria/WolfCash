@php
    $eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
@endphp
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Veranstaltung {{ $event->name }}</title>
    <style>
        @page {
            margin: 18mm 15mm 16mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5pt;
            color: #1b1a17;
        }

        h1 {
            margin: 0;
            font-size: 17pt;
        }

        h2 {
            margin: 18px 0 6px;
            font-size: 11.5pt;
        }

        .muted {
            color: #6b675e;
        }


        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 4px 6px;
            border-bottom: 1px solid #e3e0d8;
            text-align: left;
            vertical-align: top;
        }

        th {
            font-size: 8pt;
            text-transform: uppercase;
            color: #6b675e;
            border-bottom: 1px solid #b9b5ab;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .kpis td {
            width: 25%;
            padding: 6px 8px;
            border: 1px solid #e3e0d8;
        }

        .kpis .label {
            font-size: 7.5pt;
            text-transform: uppercase;
            color: #6b675e;
        }

        .kpis .value {
            margin-top: 2px;
            font-size: 12pt;
            font-weight: bold;
        }

        .footer {
            margin-top: 18px;
            font-size: 7.5pt;
        }
    </style>
</head>
<body>

<h1>Veranstaltung: {{ $event->name }}</h1>
<div class="muted">
    {{ $businessName }} · {{ $event->periodLabel() }} · {{ $closed_days }} abgeschlossene{{ $closed_days === 1 ? 'r' : '' }} Tag{{ $closed_days === 1 ? '' : 'e' }}
</div>
@if($club_filter)
    <div style="margin-top: 4px;"><strong>Nur {{ $club_filter['name'] }}:</strong> Positionen und Stornos dieses Vereins, vom Verein kassierte Zahlungen. „Bezahlt“ ist der Umsatz des Vereins.</div>
@endif
@if($open_days > 0)
    <div style="margin-top: 4px;"><strong>Achtung:</strong> {{ $open_days }} Tag{{ $open_days === 1 ? ' ist' : 'e sind' }} noch nicht abgeschlossen und fehlen in dieser Auswertung.</div>
@endif

<h2>Tage</h2>
<table>
    <thead><tr><th>Tag</th><th>Status</th><th class="num">Bestellungen</th><th class="num">Bezahlt</th></tr></thead>
    <tbody>
    @foreach($days as $day)
        <tr>
            <td>{{ $day['date']->locale('de')->translatedFormat('D, d.m.Y') }}</td>
            <td>{{ match ($day['status']) { 'closed' => 'abgeschlossen', 'open' => 'noch nicht abgeschlossen', default => 'kein Betrieb' } }}</td>
            <td class="num">{{ $day['orders'] }}</td>
            <td class="num">{{ $day['status'] === 'closed' ? $eur($day['paid_amount']) : '–' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<h2>Kennzahlen gesamt</h2>
<table class="kpis">
    <tr>
        <td><div class="label">Verrechenbarer Umsatz</div><div class="value">{{ $eur($summary['payable_amount']) }}</div></td>
        <td><div class="label">Bezahlt</div><div class="value">{{ $eur($summary['paid_amount']) }}</div></td>
        <td><div class="label">Storniert</div><div class="value">{{ $eur($summary['cancelled_amount']) }}</div></td>
        <td><div class="label">Ursprünglicher Wert</div><div class="value">{{ $eur($summary['gross_amount']) }}</div></td>
    </tr>
    <tr>
        <td><div class="label">Bar</div><div class="value">{{ $eur($summary['cash_amount']) }}</div></td>
        <td><div class="label">Karte</div><div class="value">{{ $eur($summary['card_amount']) }}</div></td>
        <td><div class="label">Bons eingelöst (nicht im Umsatz)</div><div class="value">{{ $eur($summary['voucher_amount']) }}</div></td>
        <td><div class="label">Zahlungen</div><div class="value">{{ $summary['payments_count'] }}</div></td>
    </tr>
</table>

<table style="margin-top: 6px;">
    <tr>
        <td>Bestellungen: <strong>{{ $summary['orders_total'] }}</strong></td>
        <td>bezahlt: {{ $summary['orders_paid'] }}</td>
        <td>Vollstornos: {{ $summary['orders_cancelled'] }}</td>
        <td>Stornovorgänge: {{ $summary['cancellations_count'] }} ({{ $summary['cancelled_quantity'] }} Stk.)</td>
    </tr>
</table>

@if($show_clubs)
    @include('admin.partials.club-settlement-pdf', ['settlement' => $settlement, 'clubTitle' => $club_filter ? 'Abrechnung '.$club_filter['name'] : 'Je Verein'])
@endif

@include('admin.partials.tax-figures-pdf', ['taxes' => $taxes])
@include('admin.partials.festival-figures-pdf', ['helpers' => $helpers, 'discounts' => [], 'cashCounts' => [], 'tips' => $tips, 'promotions' => $promotions])

@if($discounts !== [])
    <h2>Rabatte nach Begründung · {{ $eur($summary['discount_amount']) }}</h2>
    <table>
        <thead><tr><th>Begründung</th><th class="num">Stück</th><th class="num">Rabatt</th></tr></thead>
        <tbody>
        @foreach($discounts as $discount)
            <tr><td>{{ $discount['reason'] }}</td><td class="num">{{ $discount['quantity'] }}</td><td class="num">{{ $eur($discount['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($cash_counts !== [])
    <h2>Kassensturz · Differenz gesamt {{ $eur($summary['cash_difference']) }}</h2>
    <table>
        <thead><tr><th>Tag</th><th>Kellner / Kassa</th><th class="num">Soll</th><th class="num">Ist</th><th class="num">Differenz</th></tr></thead>
        <tbody>
        @foreach($cash_counts as $count)
            <tr>
                <td>{{ $count['date'] }}</td>
                <td>{{ $count['name'] }}@unless($count['counted']) <em>(nicht gezählt)</em>@endunless</td>
                <td class="num">{{ $eur($count['expected_amount']) }}</td>
                <td class="num">{{ $count['counted'] ? $eur($count['counted_amount']) : '–' }}</td>
                <td class="num">{{ $count['counted'] ? $eur($count['difference']) : '–' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>Verkaufte Produkte ({{ count($products) }})</h2>
@if($products === [])
    <p class="muted">Keine verkauften Produkte.</p>
@else
    <table>
        <thead><tr><th>Produkt</th><th class="num">Menge</th><th class="num">Umsatz</th></tr></thead>
        <tbody>
        @foreach($products as $product)
            <tr><td>{{ $product['name'] }}</td><td class="num">{{ $product['quantity'] }}</td><td class="num">{{ $eur($product['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="footer muted">
    Erstellt am {{ $generatedAt->format('d.m.Y H:i') }} aus den gespeicherten Tagesabschlüssen. WolfCash erstellt keine RKSV-Belege.
</div>

</body>
</html>