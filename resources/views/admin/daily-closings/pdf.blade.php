@php
    $eur = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
@endphp
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Tagesabschluss {{ $closing->business_date->format('d.m.Y') }}</title>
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

<h1>Tagesabschluss</h1>
<div class="muted">
    {{ $businessName }} ·
    {{ $closing->business_date->locale('de')->translatedFormat('l, d. F Y') }}
</div>
<div class="muted">
    Abschluss #{{ $closing->id }} · abgeschlossen am {{ $closing->closed_at->format('d.m.Y H:i') }} durch {{ $closedBy }}
</div>
@if($clubFilter)
    <div style="margin-top: 4px;"><strong>Nur {{ $clubFilter['name'] }}:</strong> Positionen und Stornos dieses Vereins, vom Verein kassierte Zahlungen. „Bezahlt“ ist der Umsatz des Vereins.</div>
@endif

<h2>Kennzahlen</h2>
<table class="kpis">
    <tr>
        <td><div class="label">Verrechenbarer Umsatz</div><div class="value">{{ $eur($summary['payable_amount'] ?? $closing->payable_amount) }}</div></td>
        <td><div class="label">Bezahlt</div><div class="value">{{ $eur($summary['paid_amount'] ?? $closing->paid_amount) }}</div></td>
        <td><div class="label">Storniert</div><div class="value">{{ $eur($summary['cancelled_amount'] ?? $closing->cancelled_amount) }}</div></td>
        <td><div class="label">Ursprünglicher Wert</div><div class="value">{{ $eur($summary['gross_amount'] ?? $closing->gross_amount) }}</div></td>
    </tr>
    <tr>
        <td><div class="label">Bar</div><div class="value">{{ $eur($summary['cash_amount'] ?? $closing->cash_amount) }}</div></td>
        <td><div class="label">Karte</div><div class="value">{{ $eur($summary['card_amount'] ?? $closing->card_amount) }}</div></td>
        <td><div class="label">Bons eingelöst (nicht im Umsatz)</div><div class="value">{{ $eur($summary['voucher_amount'] ?? 0) }}</div></td>
        <td><div class="label">Zahlungen</div><div class="value">{{ $summary['payments_count'] ?? $closing->payments_count }}</div></td>
    </tr>
</table>

<table style="margin-top: 6px;">
    <tr>
        <td>Bestellungen: <strong>{{ $summary['orders_total'] ?? $closing->orders_total }}</strong></td>
        <td>bezahlt: {{ $summary['orders_paid'] ?? $closing->orders_paid }}</td>
        <td>Vollstornos: {{ $summary['orders_cancelled'] ?? $closing->orders_cancelled }}</td>
        <td>Stornovorgänge: {{ $summary['cancellations_count'] ?? $closing->cancellations_count }} ({{ $summary['cancelled_quantity'] ?? $closing->cancelled_quantity }} Stk.)</td>
    </tr>
</table>

@if($showClubs)
    @include('admin.partials.club-settlement-pdf', ['clubTitle' => $clubFilter ? 'Abrechnung '.$clubFilter['name'] : 'Je Verein'])
@endif

@include('admin.partials.tax-figures-pdf')
@include('admin.partials.festival-figures-pdf')

<h2>Verkaufte Produkte ({{ count($products) }})</h2>
@if($products === [])
    <p class="muted">Keine verkauften Produkte.</p>
@else
    <table>
        <thead>
        <tr>
            <th>Produkt</th>
            <th class="num">Menge</th>
            <th class="num">Umsatz</th>
        </tr>
        </thead>
        <tbody>
        @foreach($products as $product)
            <tr>
                <td>{{ $product['name'] }}</td>
                <td class="num">{{ $product['quantity'] }}</td>
                <td class="num">{{ $eur($product['amount']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>Zahlungen ({{ count($payments) }})</h2>
@if($payments === [])
    <p class="muted">Keine Zahlungen.</p>
@else
    <table>
        <thead>
        <tr>
            <th>Zeit</th>
            <th>Bestellung</th>
            <th>Tisch</th>
            <th>Zahlungsart</th>
            <th class="num">Betrag</th>
        </tr>
        </thead>
        <tbody>
        @foreach($payments as $payment)
            <tr>
                <td>{{ isset($payment['created_at']) ? \Illuminate\Support\Carbon::parse($payment['created_at'])->timezone(config('app.timezone'))->format('H:i') : '–' }}</td>
                <td>#{{ $payment['order_id'] ?? '–' }}</td>
                <td>{{ $payment['table_number'] ?? '–' }}</td>
                <td>{{ \App\Models\Payment::methodLabel($payment['payment_method'] ?? null) }}</td>
                <td class="num">{{ $eur($payment['amount'] ?? 0) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($cancellations !== [])
    <h2>Stornos ({{ count($cancellations) }})</h2>
    <table>
        <thead>
        <tr>
            <th>Produkt</th>
            <th>Tisch</th>
            <th>Grund</th>
            <th class="num">Menge</th>
            <th class="num">Wert</th>
        </tr>
        </thead>
        <tbody>
        @foreach($cancellations as $cancellation)
            <tr>
                <td>{{ $cancellation['product_name'] ?? 'Unbekanntes Produkt' }}</td>
                <td>{{ $cancellation['table_number'] ?? '–' }}</td>
                <td>{{ $cancellation['reason'] ?? '–' }}</td>
                <td class="num">{{ $cancellation['quantity'] ?? 0 }}</td>
                <td class="num">{{ $eur((float) ($cancellation['price'] ?? 0) * (int) ($cancellation['quantity'] ?? 0)) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="footer muted">
    Erstellt am {{ $generatedAt->format('d.m.Y H:i') }} · Werte aus dem gespeicherten, unveränderlichen Tagesabschluss.
</div>

</body>
</html>
