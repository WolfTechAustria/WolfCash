{{-- Umsatz je Steuersatz (PDF). Erwartet $eur, optional $taxes. --}}
@php
    $taxes ??= [];
    $byClub = collect($taxes)->groupBy('club_id');
    $showClubNames = $byClub->count() > 1 || \App\Models\Club::isMulti();
@endphp

@if($taxes !== [])
    <h2>Umsatz je Steuersatz</h2>
    @foreach($byClub as $clubId => $rows)
        @php($totals = \App\Support\TaxBreakdown::totals($rows->all()))
        <table>
            <thead><tr><th>{{ $showClubNames ? \App\Models\Club::resolve($clubId)->name : 'Satz' }}</th><th class="num">Netto</th><th class="num">USt</th><th class="num">Brutto</th></tr></thead>
            <tbody>
            @foreach($rows as $row)
                <tr><td>{{ $row['letter'] }} · {{ \App\Support\TaxRate::label($row['rate']) }}</td><td class="num">{{ $eur($row['net']) }}</td><td class="num">{{ $eur($row['tax']) }}</td><td class="num">{{ $eur($row['gross']) }}</td></tr>
            @endforeach
            <tr><td><strong>Summe</strong></td><td class="num"><strong>{{ $eur($totals['net']) }}</strong></td><td class="num"><strong>{{ $eur($totals['tax']) }}</strong></td><td class="num"><strong>{{ $eur($totals['gross']) }}</strong></td></tr>
            </tbody>
        </table>
    @endforeach
@endif
