{{-- Festbetrieb (PDF). Erwartet $summary, $eur, optional $helpers, $discounts, $cashCounts, $tips, $promotions. --}}
@php
    $tips ??= [];
    $promotions ??= [];
    $helpers ??= [];
    $discounts ??= [];
    $cashCounts ??= [];
    $hasDeposit = abs((float) ($summary['deposit_collected'] ?? 0)) > 0.004 || abs((float) ($summary['deposit_returned'] ?? 0)) > 0.004;
@endphp

@if($hasDeposit)
    <h2>Pfand (kein Umsatz)</h2>
    <table>
        <tr>
            <td>Eingenommen</td><td class="num">{{ $eur($summary['deposit_collected'] ?? 0) }}</td>
            <td>Zurückgegeben</td><td class="num">{{ $eur($summary['deposit_returned'] ?? 0) }}</td>
            <td>Offen</td><td class="num"><strong>{{ $eur($summary['deposit_balance'] ?? 0) }}</strong></td>
        </tr>
    </table>
@endif

@if($helpers !== [])
    <h2>Helfer-Verpflegung · {{ $eur($summary['helper_amount'] ?? collect($helpers)->sum('amount')) }}</h2>
    <table>
        <thead><tr><th>Helfer</th><th class="num">Buchungen</th><th class="num">Betrag</th></tr></thead>
        <tbody>
        @foreach($helpers as $helper)
            <tr><td>{{ $helper['name'] }}</td><td class="num">{{ $helper['count'] }}</td><td class="num">{{ $eur($helper['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($discounts !== [])
    <h2>Rabatte · {{ $eur($summary['discount_amount'] ?? collect($discounts)->sum('amount')) }}</h2>
    <table>
        <thead><tr><th>Artikel</th><th>Tisch</th><th class="num">%</th><th class="num">Rabatt</th><th>Begründung</th><th>Gerät</th></tr></thead>
        <tbody>
        @foreach($discounts as $discount)
            <tr>
                <td>{{ $discount['quantity'] }}× {{ $discount['product_name'] }}</td>
                <td>{{ $discount['table_number'] ?? '–' }}</td>
                <td class="num">{{ $discount['percent'] }} %</td>
                <td class="num">{{ $eur($discount['amount']) }}</td>
                <td>{{ $discount['reason'] }}</td>
                <td>{{ $discount['origin'] ?? '–' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($promotions !== [])
    <h2>Preisaktionen · Nachlass {{ $eur(collect($promotions)->sum('savings')) }}</h2>
    <table>
        <thead><tr><th>Aktion</th><th class="num">Stück</th><th class="num">Umsatz</th><th class="num">Nachlass</th></tr></thead>
        <tbody>
        @foreach($promotions as $promotion)
            <tr><td>{{ $promotion['name'] }}</td><td class="num">{{ $promotion['quantity'] }}</td><td class="num">{{ $eur($promotion['revenue']) }}</td><td class="num">{{ $eur($promotion['savings']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($tips !== [])
    <h2>Trinkgeld (Karte, kein Umsatz) · {{ $eur(collect($tips)->sum('amount')) }}</h2>
    <table>
        <thead><tr><th>Kellner / Kassa</th><th class="num">Zahlungen</th><th class="num">Trinkgeld</th></tr></thead>
        <tbody>
        @foreach($tips as $tip)
            <tr><td>{{ $tip['name'] }}</td><td class="num">{{ $tip['count'] }}</td><td class="num">{{ $eur($tip['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($cashCounts !== [])
    <h2>Kassensturz · Differenz {{ $eur(collect($cashCounts)->sum('difference')) }}</h2>
    <table>
        <thead><tr><th>Kellner / Kassa</th><th class="num">Wechselgeld</th><th class="num">Bar</th><th class="num">Abgeschöpft</th><th class="num">Soll</th><th class="num">Ist</th><th class="num">Differenz</th></tr></thead>
        <tbody>
        @foreach($cashCounts as $count)
            <tr>
                <td>{{ $count['name'] }}@unless($count['counted']) <em>(nicht gezählt)</em>@endunless</td>
                <td class="num">{{ $eur($count['opening_float']) }}</td>
                <td class="num">{{ $eur($count['cash_sales']) }}</td>
                <td class="num">{{ $eur($count['skimmed_amount'] ?? 0) }}</td>
                <td class="num">{{ $eur($count['expected_amount']) }}</td>
                <td class="num">{{ $count['counted'] ? $eur($count['counted_amount']) : '–' }}</td>
                <td class="num">{{ $count['counted'] ? $eur($count['difference']) : '–' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
