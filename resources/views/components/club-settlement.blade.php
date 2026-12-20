@props(['settlement' => [], 'filter' => null])

@php
    $clubRows = $settlement['clubs'] ?? [];
    $transfers = $settlement['transfers'] ?? [];
    $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
    $showHelper = collect($clubRows)->contains(fn ($club) => abs((float) ($club['helper'] ?? 0)) > 0.004);
    $showDeposit = collect($clubRows)->contains(fn ($club) => abs((float) ($club['deposit'] ?? 0)) > 0.004);
@endphp

{{-- Abrechnung je Verein und Verrechnung zwischen den Vereinen --}}
<section {{ $attributes->merge(['class' => 'mb-6']) }}>
    <h2 class="mb-2 font-display text-lg font-semibold">
        {{ $filter ? 'Abrechnung '.$filter['name'] : 'Je Verein' }}
    </h2>

    @if($clubRows !== [])
        <div class="overflow-x-auto rounded-2xl border border-line">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Verein</th>
                    <th class="px-4 py-3 text-right font-medium">Umsatz</th>
                    <th class="px-4 py-3 text-right font-medium">Bar kassiert</th>
                    <th class="px-4 py-3 text-right font-medium">Karte kassiert</th>
                    <th class="px-4 py-3 text-right font-medium">Rechnung</th>
                    <th class="px-4 py-3 text-right font-medium">Auf Haus</th>
                    @if($showHelper)
                        <th class="px-4 py-3 text-right font-medium">Helfer</th>
                    @endif
                    @if($showDeposit)
                        <th class="px-4 py-3 text-right font-medium">Pfand</th>
                    @endif
                </tr>
                </thead>
                <tbody class="divide-y divide-line">
                @foreach($clubRows as $club)
                    <tr>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center gap-2 font-medium">
                                <span class="inline-block size-3 rounded-full border border-line" @if($club['color']) style="background-color: {{ $club['color'] }}" @endif></span>
                                {{ $club['name'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $euro($club['revenue']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $euro($club['cash']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $euro($club['card']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-dim">{{ $euro($club['invoice']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-dim">{{ $euro($club['house']) }}</td>
                        @if($showHelper)
                            <td class="px-4 py-3 text-right tabular-nums text-dim">{{ $euro($club['helper'] ?? 0) }}</td>
                        @endif
                        @if($showDeposit)
                            <td class="px-4 py-3 text-right tabular-nums text-dim">{{ $euro($club['deposit'] ?? 0) }}</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="mt-3 rounded-2xl border border-line bg-surface p-4">
        <p class="text-xs font-medium uppercase tracking-wide text-dim">Verrechnung</p>

        @forelse($transfers as $transfer)
            <p class="mt-2 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span><span class="font-medium">{{ $transfer['from'] }}</span> zahlt an <span class="font-medium">{{ $transfer['to'] }}</span></span>
                <span class="font-display text-lg font-semibold tabular-nums">{{ $euro($transfer['amount']) }}</span>
            </p>
        @empty
            <p class="mt-2 text-sm text-dim">Keine Verrechnung nötig – jeder Verein hat nur für sich kassiert.</p>
        @endforelse

        <p class="mt-3 text-xs text-dim">
            Umsatz = Anteil an den bezahlten Positionen (Verein der Kategorie). Kassiert = vom Gerät, Terminal oder Tisch des Vereins eingenommen.
            Bar, Karte und Rechnung werden verrechnet, Bons, „Auf Haus“ und Helfer nicht. Pfand bleibt beim kassierenden Verein (kein Umsatz).
        </p>
    </div>
</section>
