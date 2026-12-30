<div>

    @php
        $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
        $columns = 7 + ($show_cash_counts ? 2 : 0);
        $input = 'w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm focus:border-accent focus:outline-none';
        $label = 'mb-1.5 block text-xs font-semibold uppercase tracking-wide text-dim';
    @endphp

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Kellner-Endauswertung</h1>
            <p class="mt-1 text-sm text-dim">
                {{ $from->isSameDay($to) ? $from->format('d.m.Y') : $from->format('d.m.').'–'.$to->format('d.m.Y') }}
                @if($restrictedClub) · nur <span class="font-medium text-ink">{{ $restrictedClub->name }}</span> @endif
            </p>
        </div>

        <button
            type="button"
            wire:click="exportExcel"
            wire:loading.attr="disabled"
            wire:target="exportExcel"
            @disabled($rows->isEmpty())
            class="rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink disabled:opacity-50"
        >
            <span wire:loading.remove wire:target="exportExcel">Excel exportieren</span>
            <span wire:loading wire:target="exportExcel">Wird erstellt …</span>
        </button>
    </div>

    <div class="mb-5 grid gap-3 rounded-2xl border border-line bg-surface p-4 sm:grid-cols-2 xl:grid-cols-4">
        <div>
            <label for="waiter-period" class="{{ $label }}">Zeitraum</label>
            <select id="waiter-period" wire:model.live="period" class="{{ $input }}">
                <option value="today">Heute</option>
                <option value="yesterday">Gestern</option>
                <option value="custom">Benutzerdefiniert</option>
                @if($events->isNotEmpty())
                    <optgroup label="Veranstaltungen">
                        @foreach($events as $event)
                            <option value="event-{{ $event->id }}">{{ $event->name }} ({{ $event->periodLabel() }})</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
        </div>

        @if($period === 'custom')
            <div>
                <label for="waiter-from" class="{{ $label }}">Von</label>
                <input id="waiter-from" type="date" wire:model.live="dateFrom" class="{{ $input }}">
            </div>
            <div>
                <label for="waiter-to" class="{{ $label }}">Bis</label>
                <input id="waiter-to" type="date" wire:model.live="dateTo" class="{{ $input }}">
                <p class="mt-1 text-xs text-dim">höchstens {{ $maxDays }} Tage</p>
            </div>
        @endif

        @if($clubs->isNotEmpty())
            <div>
                <label for="waiter-club" class="{{ $label }}">Verein</label>
                <select id="waiter-club" wire:model.live="club" class="{{ $input }}">
                    <option value="">Alle Vereine</option>
                    @foreach($clubs as $clubOption)
                        <option value="{{ $clubOption->id }}">{{ $clubOption->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Kellner</th>
                    <th class="px-4 py-3 text-right font-medium">Boniert</th>
                    <th class="px-4 py-3 text-right font-medium">Storniert</th>
                    <th class="px-4 py-3 text-right font-medium">Kassiert</th>
                    <th class="px-4 py-3 text-right font-medium">Bar</th>
                    <th class="px-4 py-3 text-right font-medium">Karte</th>
                    <th class="px-4 py-3 text-right font-medium">Trinkgeld (Karte)</th>
                    @if($show_cash_counts)
                        <th class="px-4 py-3 text-right font-medium">Bar abzuliefern</th>
                        <th class="px-4 py-3 text-right font-medium">Kassensturz</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($rows as $row)
                    <tr wire:key="waiter-{{ $row['key'] }}" class="tabular-nums">
                        <td class="px-4 py-3">
                            <button
                                type="button"
                                wire:click="toggle('{{ $row['key'] }}')"
                                aria-expanded="{{ $open === $row['key'] ? 'true' : 'false' }}"
                                class="text-left font-medium transition hover:text-accent"
                            >
                                <span aria-hidden="true" class="inline-block w-4 text-dim">{{ $open === $row['key'] ? '▾' : '▸' }}</span>{{ $row['name'] }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['booked']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['cancelled']) }}</td>
                        <td class="px-4 py-3 text-right font-medium whitespace-nowrap">{{ $euro($row['paid']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['cash']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['card']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['tips']) }}</td>
                        @if($show_cash_counts)
                            <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['cash_due']) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if($row['count_status'] === 'counted')
                                    <span class="{{ abs($row['difference']) >= 0.005 ? 'text-occupied' : 'text-free' }}">Differenz {{ $euro($row['difference']) }}</span>
                                @elseif($row['count_status'] === 'open')
                                    <span class="text-occupied">noch nicht gezählt</span>
                                @else
                                    <span class="text-dim">–</span>
                                @endif
                            </td>
                        @endif
                    </tr>

                    @if($open === $row['key'])
                        <tr wire:key="waiter-{{ $row['key'] }}-details">
                            <td colspan="{{ $columns }}" class="bg-surface-2 px-4 py-4">
                                <div class="grid gap-6 lg:grid-cols-2">
                                    <div>
                                        <h2 class="mb-1 font-display font-semibold">Abrechnung</h2>
                                        <dl class="divide-y divide-line">
                                            @foreach([
                                                ['Bar', $row['cash'], true],
                                                ['Karte', $row['card'], true],
                                                ['Rechnung', $row['invoice'], false],
                                                ['Bon/Gutschein', $row['voucher'], false],
                                                ['Helfer', $row['helper'], false],
                                                ['Auf Haus', $row['house'], false],
                                                ['Pfand (Saldo)', $row['deposit'], false],
                                                ['Gewährte Rabatte', $row['discounts'], false],
                                                ['Wechselgeld', $row['float'], false],
                                                ['Abgeschöpft', $row['skimmed'], false],
                                                ['Gezählt', $row['counted'], false],
                                            ] as [$name, $value, $always])
                                                @if($always || abs($value) >= 0.005)
                                                    <div class="flex justify-between gap-3 py-1.5">
                                                        <dt>{{ $name }}</dt>
                                                        <dd class="tabular-nums">{{ $euro($value) }}</dd>
                                                    </div>
                                                @endif
                                            @endforeach
                                            <div class="flex justify-between gap-3 py-1.5">
                                                <dt>Anzahl Zahlungen</dt>
                                                <dd class="tabular-nums">{{ $row['payments_count'] }}</dd>
                                            </div>
                                        </dl>
                                    </div>
                                    <div>
                                        <h2 class="mb-1 font-display font-semibold">Bonierte Artikel</h2>
                                        <div class="divide-y divide-line">
                                            @forelse($row['products'] as $product)
                                                <div class="flex justify-between gap-3 py-1.5">
                                                    <span><span class="tabular-nums">{{ $product['quantity'] }}×</span> {{ $product['name'] }}</span>
                                                    <span class="tabular-nums">{{ $euro($product['amount']) }}</span>
                                                </div>
                                            @empty
                                                <p class="py-1.5 text-dim">Nichts boniert.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="{{ $columns }}" class="px-4 py-8 text-center text-dim">Keine Buchungen in diesem Zeitraum.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot class="border-t-2 border-line font-semibold tabular-nums">
                    <tr>
                        <td class="px-4 py-3">Summe</td>
                        @foreach(['booked', 'cancelled', 'paid', 'cash', 'card', 'tips'] as $field)
                            <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($totals[$field]) }}</td>
                        @endforeach
                        @if($show_cash_counts)
                            <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($totals['cash_due']) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">Differenz {{ $euro($totals['difference']) }}</td>
                        @endif
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    <p class="mt-3 text-xs text-dim">
        Boniert und storniert zählen beim Kellner, der boniert hat, kassiert beim Kellner, der abgerechnet hat.
        Pfand und eingelöste Bons sind kein Umsatz. Trainingsbuchungen zählen nicht.
    </p>
</div>
