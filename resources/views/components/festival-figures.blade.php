@props(['summary' => [], 'helpers' => [], 'discounts' => [], 'cashCounts' => null, 'tips' => [], 'promotions' => []])

@php
    $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
    $hasDeposit = abs((float) ($summary['deposit_collected'] ?? 0)) > 0.004 || abs((float) ($summary['deposit_returned'] ?? 0)) > 0.004;
    $hasHelpers = $helpers !== [];
    $hasDiscounts = $discounts !== [];
    $hasCounts = ! empty($cashCounts);
    $hasTips = $tips !== [];
    $hasPromotions = $promotions !== [];
@endphp

{{-- Festbetrieb: Pfand, Helfer, Rabatte, Trinkgeld, Preisaktionen, Kassensturz --}}
@if($hasDeposit || $hasHelpers || $hasDiscounts || $hasCounts || $hasTips || $hasPromotions)
    <section {{ $attributes->merge(['class' => 'mb-6 flex flex-col gap-4']) }}>

        @if($hasDeposit)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <h2 class="font-display text-lg font-semibold">Pfand</h2>
                <p class="mt-1 text-xs text-dim">Kein Umsatz. Die Bar-Summe enthält Pfand und Pfand-Auszahlungen.</p>
                <div class="mt-3 grid grid-cols-3 gap-2.5 text-sm">
                    <div class="rounded-xl bg-surface-2 p-3">
                        <p class="text-xs uppercase tracking-wide text-dim">Eingenommen</p>
                        <p class="font-display text-lg font-semibold tabular-nums">{{ $euro($summary['deposit_collected'] ?? 0) }}</p>
                    </div>
                    <div class="rounded-xl bg-surface-2 p-3">
                        <p class="text-xs uppercase tracking-wide text-dim">Zurückgegeben</p>
                        <p class="font-display text-lg font-semibold tabular-nums">{{ $euro($summary['deposit_returned'] ?? 0) }}</p>
                    </div>
                    <div class="rounded-xl bg-surface-2 p-3">
                        <p class="text-xs uppercase tracking-wide text-dim">Offen</p>
                        <p class="font-display text-lg font-semibold tabular-nums">{{ $euro($summary['deposit_balance'] ?? 0) }}</p>
                    </div>
                </div>
            </div>
        @endif

        @if($hasHelpers)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">Helfer-Verpflegung</h2>
                    <span class="font-display font-semibold tabular-nums">{{ $euro($summary['helper_amount'] ?? collect($helpers)->sum('amount')) }}</span>
                </div>
                <div class="mt-2 divide-y divide-line text-sm">
                    @foreach($helpers as $helper)
                        <div class="flex justify-between gap-3 py-1.5">
                            <span>{{ $helper['name'] }} <span class="text-dim">· {{ $helper['count'] }} Buchung{{ $helper['count'] === 1 ? '' : 'en' }}</span></span>
                            <span class="tabular-nums">{{ $euro($helper['amount']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($hasDiscounts)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">Rabatte</h2>
                    <span class="font-display font-semibold tabular-nums">{{ $euro($summary['discount_amount'] ?? collect($discounts)->sum('amount')) }}</span>
                </div>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-xs uppercase tracking-wide text-dim">
                            <tr>
                                <th class="py-1.5 text-left font-medium">Artikel</th>
                                <th class="py-1.5 text-right font-medium">%</th>
                                <th class="py-1.5 text-right font-medium">Rabatt</th>
                                <th class="py-1.5 pl-3 text-left font-medium">Begründung</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach($discounts as $discount)
                                <tr>
                                    <td class="py-1.5">{{ $discount['quantity'] }}× {{ $discount['product_name'] }} <span class="text-dim">· Tisch {{ $discount['table_number'] ?? '–' }}@if($discount['origin']) · {{ $discount['origin'] }}@endif</span></td>
                                    <td class="py-1.5 text-right tabular-nums">{{ $discount['percent'] }} %</td>
                                    <td class="py-1.5 text-right tabular-nums">{{ $euro($discount['amount']) }}</td>
                                    <td class="py-1.5 pl-3 text-dim">{{ $discount['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if($hasPromotions)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">Preisaktionen</h2>
                    <span class="text-sm text-dim tabular-nums">Nachlass {{ $euro(collect($promotions)->sum('savings')) }}</span>
                </div>
                <p class="mt-1 text-xs text-dim">Der Umsatz enthält bereits den Aktionspreis.</p>
                <div class="mt-2 divide-y divide-line text-sm">
                    @foreach($promotions as $promotion)
                        <div class="flex flex-wrap justify-between gap-3 py-1.5">
                            <span>{{ $promotion['name'] }} <span class="text-dim">· {{ $promotion['quantity'] }} Stück</span></span>
                            <span class="tabular-nums text-dim">Umsatz {{ $euro($promotion['revenue']) }} · Nachlass {{ $euro($promotion['savings']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($hasTips)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">Trinkgeld (Karte)</h2>
                    <span class="font-display font-semibold tabular-nums">{{ $euro(collect($tips)->sum('amount')) }}</span>
                </div>
                <p class="mt-1 text-xs text-dim">Kein Umsatz. Zusätzlich zur Kartenzahlung abgebucht und an die Kellner auszuzahlen.</p>
                <div class="mt-2 divide-y divide-line text-sm">
                    @foreach($tips as $tip)
                        <div class="flex justify-between gap-3 py-1.5">
                            <span>{{ $tip['name'] }} <span class="text-dim">· {{ $tip['count'] }} Zahlung{{ $tip['count'] === 1 ? '' : 'en' }}</span></span>
                            <span class="tabular-nums">{{ $euro($tip['amount']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($hasCounts)
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold">Kassensturz</h2>
                    <span class="font-display font-semibold tabular-nums">Differenz {{ $euro(collect($cashCounts)->sum('difference')) }}</span>
                </div>
                <div class="mt-2 divide-y divide-line text-sm">
                    @foreach($cashCounts as $count)
                        <div class="flex flex-wrap justify-between gap-3 py-1.5">
                            <span>
                                {{ $count['name'] }}
                                @if(($count['skimmed_amount'] ?? 0) > 0)
                                    <span class="text-xs text-dim">· abgeschöpft {{ $euro($count['skimmed_amount']) }}</span>
                                @endif
                            </span>
                            @if($count['counted'])
                                <span class="tabular-nums text-dim">Soll {{ $euro($count['expected_amount']) }} · Ist {{ $euro($count['counted_amount']) }} · <span class="{{ abs((float) $count['difference']) >= 0.005 ? 'text-occupied' : 'text-free' }}">Differenz {{ $euro($count['difference']) }}</span></span>
                            @else
                                <span class="tabular-nums text-occupied">nicht gezählt · Soll {{ $euro($count['expected_amount']) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </section>
@endif
