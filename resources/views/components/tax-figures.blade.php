@props(['taxes' => []])

@php
    $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
    $byClub = collect($taxes)->groupBy('club_id');
    $showClubNames = $byClub->count() > 1 || \App\Models\Club::isMulti();
@endphp

{{-- Umsatz je Steuersatz (nur Vereine, die Umsatzsteuer ausweisen) --}}
@if($taxes !== [])
    <section {{ $attributes->merge(['class' => 'mb-6 rounded-2xl border border-line bg-surface p-4']) }}>
        <h2 class="font-display text-lg font-semibold">Umsatz je Steuersatz</h2>
        <p class="mt-1 text-xs text-dim">Bezahlte Positionen inklusive Pfand, ohne Trinkgeld. Netto und USt aus den Bruttopreisen berechnet.</p>

        @foreach($byClub as $clubId => $rows)
            @php($totals = \App\Support\TaxBreakdown::totals($rows->all()))
            <div class="mt-3 overflow-x-auto">
                @if($showClubNames)
                    <p class="mb-1 text-sm font-medium">{{ \App\Models\Club::resolve($clubId)->name }}</p>
                @endif
                <table class="w-full text-sm">
                    <thead class="text-xs uppercase tracking-wide text-dim">
                        <tr>
                            <th class="py-1.5 text-left font-medium">Satz</th>
                            <th class="py-1.5 text-right font-medium">Netto</th>
                            <th class="py-1.5 text-right font-medium">USt</th>
                            <th class="py-1.5 text-right font-medium">Brutto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach($rows as $row)
                            <tr>
                                <td class="py-1.5">{{ $row['letter'] }} · {{ \App\Support\TaxRate::label($row['rate']) }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ $euro($row['net']) }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ $euro($row['tax']) }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ $euro($row['gross']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-semibold">
                            <td class="py-1.5">Summe</td>
                            <td class="py-1.5 text-right tabular-nums">{{ $euro($totals['net']) }}</td>
                            <td class="py-1.5 text-right tabular-nums">{{ $euro($totals['tax']) }}</td>
                            <td class="py-1.5 text-right tabular-nums">{{ $euro($totals['gross']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endforeach
    </section>
@endif
