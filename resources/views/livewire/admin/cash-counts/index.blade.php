@php
    $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
@endphp

<div>

    {{-- Kopf --}}
    <div class="mb-5 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">

        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">
                Kassensturz
            </h1>

            <p class="mt-1 text-sm text-dim">
                Wechselgeld ausgeben, zwischendurch abschöpfen und das Bargeld je Kellner bzw. Kassa nach Stückelung zählen.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                wire:click="previousDay"
                class="flex h-10 w-10 items-center justify-center rounded-xl border border-line text-dim transition hover:border-accent hover:text-accent"
                aria-label="Vorheriger Tag"
            >
                ←
            </button>

            <input
                type="date"
                wire:model.live="date"
                class="rounded-xl border border-line bg-surface px-3 py-2 text-sm focus:border-accent focus:outline-none"
            >

            <button
                type="button"
                wire:click="nextDay"
                class="flex h-10 w-10 items-center justify-center rounded-xl border border-line text-dim transition hover:border-accent hover:text-accent"
                aria-label="Nächster Tag"
            >
                →
            </button>
        </div>

    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    @if($closed)
        <div class="mb-4 rounded-lg border border-line bg-surface px-4 py-2.5 text-sm text-dim">
            Dieser Geschäftstag ist abgeschlossen. Zählungen sind nur noch einsehbar.
        </div>
    @endif

    @error('count')
        <div class="mb-4 rounded-lg bg-occupied-soft px-4 py-2.5 text-sm text-occupied">{{ $message }}</div>
    @enderror

    <div class="overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Kellner / Kassa</th>
                    <th class="px-4 py-3 text-right font-medium">Wechselgeld</th>
                    <th class="px-4 py-3 text-right font-medium">Bar laut System</th>
                    <th class="px-4 py-3 text-right font-medium">Abgeschöpft</th>
                    <th class="px-4 py-3 text-right font-medium">Soll</th>
                    <th class="px-4 py-3 text-left font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Aktion</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($holders as $holder)
                    @foreach($holder['counts'] as $count)
                        <tr wire:key="count-{{ $count->id }}" class="text-dim">
                            <td class="px-4 py-3">
                                {{ $holder['name'] }}
                                <span class="block text-xs">gezählt {{ $count->counted_at->format('H:i') }}</span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($count->opening_float) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($count->cash_sales) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($count->skimmedAmount()) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($count->expected_amount) }}</td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-fg">Ist {{ $euro($count->counted_amount) }}</span>
                                <span @class([
                                    'ml-1 rounded-full px-2 py-0.5 text-xs font-medium',
                                    'bg-free/15 text-free' => abs((float) $count->difference) < 0.005,
                                    'bg-occupied/15 text-occupied' => abs((float) $count->difference) >= 0.005,
                                ])>
                                    Differenz {{ $euro($count->difference) }}
                                </span>
                                @if($count->note)
                                    <span class="block text-xs">{{ $count->note }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    wire:click="downloadPdf({{ $count->id }})"
                                    class="rounded-lg border border-line px-3 py-1.5 text-xs font-medium text-dim transition hover:border-accent hover:text-accent"
                                >
                                    Protokoll (PDF)
                                </button>
                            </td>
                        </tr>
                    @endforeach

                    <tr wire:key="holder-{{ $holder['key'] }}">
                        <td class="px-4 py-3 font-medium">
                            {{ $holder['name'] }}
                            @if($holder['card_tips'] > 0)
                                <span class="block text-xs font-normal text-free">Kartentrinkgeld {{ $euro($holder['card_tips']) }} auszahlen</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($holder['float']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($holder['cash_sales']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $euro($holder['skimmed']) }}</td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums whitespace-nowrap">{{ $euro($holder['expected']) }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full bg-accent/10 px-2 py-0.5 text-xs font-medium text-accent">offen</span>
                            @if(! $closed && $skimLimit > 0 && $holder['expected'] >= $skimLimit)
                                <span class="ml-1 rounded-full bg-occupied/15 px-2 py-0.5 text-xs font-medium text-occupied whitespace-nowrap">Abschöpfen fällig</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @unless($closed)
                                <div class="flex justify-end gap-2">
                                    <button
                                        type="button"
                                        wire:click="openFloat('{{ $holder['key'] }}')"
                                        class="rounded-lg border border-line px-3 py-1.5 text-xs font-medium text-fg transition hover:border-accent hover:text-accent"
                                    >
                                        Wechselgeld ausgeben
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="openSkim('{{ $holder['key'] }}')"
                                        class="rounded-lg border border-line px-3 py-1.5 text-xs font-medium text-fg transition hover:border-accent hover:text-accent"
                                    >
                                        Abschöpfen
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="openCount('{{ $holder['key'] }}')"
                                        class="rounded-lg bg-accent px-3 py-1.5 text-xs font-semibold text-accent-ink"
                                    >
                                        Zählen
                                    </button>
                                </div>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-dim">
                            Keine Geräte und keine Barzahlungen an diesem Tag.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-dim">
        Soll = Wechselgeld + Barzahlungen seit der letzten Zählung (inkl. Pfand, abzüglich Pfand-Auszahlungen) − Abgeschöpft.
        Nach dem Zählen beginnt ein neuer Zeitraum, z. B. für einen Schichtwechsel.
    </p>

    {{-- Wechselgeld --}}
    @if($floatHolder)
        <div class="fixed inset-0 z-[9970] flex items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true" wire:keydown.escape.window="closeModals">
            <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-5 shadow-2xl">
                <p class="font-display text-lg font-semibold">Wechselgeld ausgeben</p>
                <p class="mt-1 text-sm text-dim">{{ $floatHolder['name'] }}</p>

                <label class="mt-4 block text-sm font-medium" for="float-amount">Betrag in €</label>
                <input
                    id="float-amount"
                    type="text"
                    inputmode="decimal"
                    wire:model="floatAmount"
                    wire:keydown.enter="saveFloat"
                    class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                >
                @error('floatAmount')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror

                <div class="mt-5 grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-line py-2.5 text-sm font-medium text-dim">Abbrechen</button>
                    <button type="button" wire:click="saveFloat" class="rounded-xl bg-accent py-2.5 text-sm font-semibold text-accent-ink">Speichern</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Abschöpfen --}}
    @if($skimHolder)
        <div class="fixed inset-0 z-[9970] flex items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true" wire:keydown.escape.window="closeModals">
            <div class="max-h-[calc(100dvh-2rem)] w-full max-w-sm overflow-y-auto rounded-2xl border border-line bg-surface p-5 shadow-2xl">
                <p class="font-display text-lg font-semibold">Abschöpfen</p>
                <p class="mt-1 text-sm text-dim">
                    {{ $skimHolder['name'] }} · laut System {{ $euro($skimHolder['expected']) }} bar, davon {{ $euro($skimHolder['float']) }} Wechselgeld
                </p>

                <label class="mt-4 block text-sm font-medium" for="skim-amount">Übernommener Betrag in €</label>
                <input
                    id="skim-amount"
                    type="text"
                    inputmode="decimal"
                    wire:model="skimAmount"
                    wire:keydown.enter="saveSkim"
                    class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                >
                <p class="mt-1 text-xs text-dim">Vor dem Speichern nachzählen.</p>
                @error('skimAmount')
                    <p class="mt-1 text-xs text-occupied">{{ $message }}</p>
                @enderror

                @if($skimHolder['open'] && $skimHolder['open']->skims->isNotEmpty())
                    <p class="mt-4 text-sm font-medium">Bereits abgeschöpft</p>
                    <div class="mt-1 divide-y divide-line text-sm">
                        @foreach($skimHolder['open']->skims as $skim)
                            <div class="flex items-center justify-between gap-3 py-1.5" wire:key="skim-{{ $skim->id }}">
                                <span class="text-dim">{{ $skim->created_at->format('H:i') }}@if($skim->createdByUser) · {{ $skim->createdByUser->name }}@endif</span>
                                <span class="flex items-center gap-3">
                                    <span class="tabular-nums">{{ $euro($skim->amount) }}</span>
                                    <button
                                        type="button"
                                        wire:click="cancelSkim({{ $skim->id }})"
                                        wire:confirm="Abschöpfung über {{ $euro($skim->amount) }} zurücknehmen?"
                                        class="text-xs font-medium text-occupied"
                                    >
                                        Zurücknehmen
                                    </button>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mt-5 grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-line py-2.5 text-sm font-medium text-dim">Abbrechen</button>
                    <button type="button" wire:click="saveSkim" wire:loading.attr="disabled" class="rounded-xl bg-accent py-2.5 text-sm font-semibold text-accent-ink">Speichern</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Zählen --}}
    @if($countHolder)
        @php
            $difference = round($this->countedTotal - $countHolder['expected'], 2);
        @endphp
        <div class="fixed inset-0 z-[9970] flex items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true" wire:keydown.escape.window="closeModals">
            <div class="max-h-[calc(100dvh-2rem)] w-full max-w-lg overflow-y-auto rounded-2xl border border-line bg-surface p-5 shadow-2xl">
                <p class="font-display text-lg font-semibold">Kassensturz · {{ $countHolder['name'] }}</p>
                <p class="mt-1 text-sm text-dim">Anzahl je Schein bzw. Münze eingeben.</p>

                <div class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
                    @foreach(\App\Models\CashCount::DENOMINATIONS as $value)
                        <label class="flex items-center justify-between gap-2 text-sm" wire:key="denomination-{{ $value }}">
                            <span class="w-14 shrink-0 text-dim">{{ \App\Models\CashCount::denominationLabel($value) }}</span>
                            <input
                                type="text"
                                inputmode="numeric"
                                wire:model.live.debounce.300ms="denominations.{{ $value }}"
                                x-on:focus="$el.select()"
                                class="w-full rounded-lg border border-line bg-surface-2 px-2 py-1.5 text-right tabular-nums focus:border-accent focus:outline-none"
                            >
                        </label>
                    @endforeach
                </div>

                <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-surface-2 p-3">
                        <p class="text-xs uppercase tracking-wide text-dim">Soll</p>
                        <p class="font-display font-semibold tabular-nums">{{ $euro($countHolder['expected']) }}</p>
                    </div>
                    <div class="rounded-xl bg-surface-2 p-3">
                        <p class="text-xs uppercase tracking-wide text-dim">Ist</p>
                        <p class="font-display font-semibold tabular-nums">{{ $euro($this->countedTotal) }}</p>
                    </div>
                    <div @class([
                        'rounded-xl p-3',
                        'bg-free-soft text-free' => abs($difference) < 0.005,
                        'bg-occupied-soft text-occupied' => abs($difference) >= 0.005,
                    ])>
                        <p class="text-xs uppercase tracking-wide">Differenz</p>
                        <p class="font-display font-semibold tabular-nums">{{ $euro($difference) }}</p>
                    </div>
                </div>

                <label class="mt-4 block text-sm font-medium" for="count-note">Notiz (optional)</label>
                <input
                    id="count-note"
                    type="text"
                    wire:model="note"
                    placeholder="z. B. Schichtwechsel, Differenz geklärt"
                    class="mt-1 w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm focus:border-accent focus:outline-none"
                >

                <div class="mt-5 grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-line py-2.5 text-sm font-medium text-dim">Abbrechen</button>
                    <button
                        type="button"
                        wire:click="saveCount"
                        wire:confirm="Kassensturz abschließen? Danach beginnt ein neuer Zeitraum."
                        class="rounded-xl bg-accent py-2.5 text-sm font-semibold text-accent-ink"
                    >
                        Abschließen
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
