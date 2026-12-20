{{-- Abrechnung je Verein und Verrechnung (PDF). Erwartet $settlement, $eur, optional $clubTitle. --}}
@php
    $showHelper = collect($settlement['clubs'] ?? [])->contains(fn ($club) => abs((float) ($club['helper'] ?? 0)) > 0.004);
    $showDeposit = collect($settlement['clubs'] ?? [])->contains(fn ($club) => abs((float) ($club['deposit'] ?? 0)) > 0.004);
@endphp
<h2>{{ $clubTitle ?? 'Je Verein' }}</h2>
<table>
    <thead>
    <tr>
        <th>Verein</th>
        <th class="num">Umsatz</th>
        <th class="num">Bar kassiert</th>
        <th class="num">Karte kassiert</th>
        <th class="num">Rechnung</th>
        <th class="num">Auf Haus</th>
        @if($showHelper)<th class="num">Helfer</th>@endif
        @if($showDeposit)<th class="num">Pfand</th>@endif
    </tr>
    </thead>
    <tbody>
    @foreach($settlement['clubs'] ?? [] as $club)
        <tr>
            <td>{{ $club['name'] }}</td>
            <td class="num"><strong>{{ $eur($club['revenue']) }}</strong></td>
            <td class="num">{{ $eur($club['cash']) }}</td>
            <td class="num">{{ $eur($club['card']) }}</td>
            <td class="num">{{ $eur($club['invoice']) }}</td>
            <td class="num">{{ $eur($club['house']) }}</td>
            @if($showHelper)<td class="num">{{ $eur($club['helper'] ?? 0) }}</td>@endif
            @if($showDeposit)<td class="num">{{ $eur($club['deposit'] ?? 0) }}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>

<h2>Verrechnung</h2>
@forelse($settlement['transfers'] ?? [] as $transfer)
    <table>
        <tr>
            <td><strong>{{ $transfer['from'] }}</strong> zahlt an <strong>{{ $transfer['to'] }}</strong></td>
            <td class="num"><strong>{{ $eur($transfer['amount']) }}</strong></td>
        </tr>
    </table>
@empty
    <p class="muted">Keine Verrechnung nötig – jeder Verein hat nur für sich kassiert.</p>
@endforelse
<p class="muted" style="font-size: 7.5pt;">
    Umsatz = Anteil an den bezahlten Positionen (Verein der Kategorie). Kassiert = vom Gerät, Terminal oder Tisch des Vereins eingenommen.
    Bar, Karte und Rechnung werden verrechnet, Bons und „Auf Haus“ nicht.
</p>

