<div class="mx-auto max-w-6xl">

    @php
        $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
    @endphp

    {{-- Kopf --}}
    <div class="mb-5 flex items-center gap-3">
        <a
            href="{{ route('admin.events') }}"
            class="flex h-10 w-10 items-center justify-center rounded-full border border-line text-dim transition hover:border-accent hover:text-accent"
        >
            ←
        </a>
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">{{ $event->name }}</h1>
            <p class="text-sm text-dim">
                {{ $event->periodLabel() }} · {{ $closed_days }} abgeschlossene{{ $closed_days === 1 ? 'r' : '' }} Tag{{ $closed_days === 1 ? '' : 'e' }}
                @if($club_filter) · nur {{ $club_filter['name'] }} @endif
            </p>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">
            {{ session('success') }}
        </div>
    @endif

    @if($open_days > 0)
        <div class="mb-4 rounded-lg border border-accent/40 bg-accent/10 px-4 py-2.5 text-sm text-accent">
            {{ $open_days }} Tag{{ $open_days === 1 ? ' ist' : 'e sind' }} noch nicht abgeschlossen und {{ $open_days === 1 ? 'fehlt' : 'fehlen' }} in der Auswertung. Abschließen unter <span class="font-medium">Tagesübersicht → Tagesabschluss durchführen</span>.
        </div>
    @endif

    {{-- PDF und E-Mail --}}
    <div class="mb-6">
        <div class="flex flex-wrap items-center gap-2">
            @if($clubs->isNotEmpty())
                <select
                    wire:model.live="clubId"
                    aria-label="Auswertung für"
                    class="rounded-full border border-line bg-surface px-4 py-2 text-sm focus:border-accent focus:outline-none"
                >
                    <option value="">Alle Vereine</option>
                    @foreach($clubs as $club)
                        <option value="{{ $club->id }}">Nur {{ $club->name }}</option>
                    @endforeach
                </select>
            @endif

            <button
                type="button"
                wire:click="downloadPdf"
                wire:loading.attr="disabled"
                wire:target="downloadPdf"
                class="rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent disabled:opacity-50"
            >
                <span wire:loading.remove wire:target="downloadPdf">PDF herunterladen</span>
                <span wire:loading wire:target="downloadPdf">Wird erstellt …</span>
            </button>

            <button
                type="button"
                wire:click="toggleMailForm"
                class="rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium transition hover:border-accent hover:text-accent"
            >
                Per E-Mail senden
            </button>
        </div>

        @if($showMailForm)
            <div class="mt-3 rounded-xl border border-line bg-surface p-3">
                @if(! $mailConfigured)
                    <p class="text-sm text-occupied">
                        E-Mail ist noch nicht eingerichtet. Ein Admin trägt den Mailserver unter
                        <span class="font-medium">Einstellungen → E-Mail</span> ein.
                    </p>
                @else
                    <form wire:submit="send" class="flex flex-col gap-2">
                        <label for="event-mail" class="text-xs text-dim">Empfänger (mehrere durch Komma getrennt)</label>
                        <input
                            id="event-mail"
                            type="text"
                            inputmode="email"
                            wire:model="recipients"
                            placeholder="buchhaltung@beispiel.at"
                            class="w-full rounded-lg border border-line bg-surface-2 px-3 py-2 text-sm"
                        >
                        @error('recipients')
                            <p class="text-sm text-occupied">{{ $message }}</p>
                        @enderror
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="send"
                            class="self-start rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="send">Senden</span>
                            <span wire:loading wire:target="send">Wird gesendet …</span>
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    {{-- Kennzahlen --}}
    <div class="mb-6 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        @foreach([
            ['Verrechenbarer Umsatz', $summary['payable_amount']],
            ['Bezahlt', $summary['paid_amount']],
            ['Bar', $summary['cash_amount']],
            ['Karte', $summary['card_amount']],
            ['Storniert', $summary['cancelled_amount']],
            ['Bons eingelöst', $summary['voucher_amount']],
            ['Helfer-Verpflegung', $summary['helper_amount']],
            ['Kassensturz-Differenz', $summary['cash_difference']],
        ] as [$label, $value])
            <div class="rounded-xl border border-line bg-surface p-3">
                <p class="text-xs uppercase tracking-wide text-dim">{{ $label }}</p>
                <p class="mt-1 font-display text-xl font-semibold tabular-nums">{{ $euro($value) }}</p>
            </div>
        @endforeach
    </div>

    {{-- Tage --}}
    <section class="mb-6">
        <h2 class="mb-2 font-display text-lg font-semibold">Tage</h2>
        <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium">Tag</th>
                        <th class="px-4 py-3 text-left font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Bestellungen</th>
                        <th class="px-4 py-3 text-right font-medium">Bezahlt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach($days as $day)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $day['date']->locale('de')->translatedFormat('D, d.m.Y') }}</td>
                            <td class="px-4 py-3">
                                @if($day['status'] === 'closed')
                                    <a href="{{ route('admin.daily-closings.show', $day['closing_id']) }}" class="font-medium text-free underline-offset-2 hover:underline">abgeschlossen</a>
                                @elseif($day['status'] === 'open')
                                    <span class="text-accent">noch nicht abgeschlossen</span>
                                @else
                                    <span class="text-dim">kein Betrieb</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $day['orders'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $day['status'] === 'closed' ? $euro($day['paid_amount']) : '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if($show_clubs)
        <x-club-settlement :settlement="$settlement" :filter="$club_filter" />
    @endif

    <x-tax-figures :taxes="$taxes" />
    <x-festival-figures :summary="$summary" :helpers="$helpers" :tips="$tips" :promotions="$promotions" />

    @if($discounts !== [])
        <section class="mb-6 rounded-2xl border border-line bg-surface p-4">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="font-display text-lg font-semibold">Rabatte nach Begründung</h2>
                <span class="font-display font-semibold tabular-nums">{{ $euro($summary['discount_amount']) }}</span>
            </div>
            <div class="mt-2 divide-y divide-line text-sm">
                @foreach($discounts as $discount)
                    <div class="flex justify-between gap-3 py-1.5">
                        <span>{{ $discount['reason'] }} <span class="text-dim">· {{ $discount['quantity'] }} Stück</span></span>
                        <span class="tabular-nums">{{ $euro($discount['amount']) }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($cash_counts !== [])
        <section class="mb-6 rounded-2xl border border-line bg-surface p-4">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="font-display text-lg font-semibold">Kassensturz</h2>
                <span class="font-display font-semibold tabular-nums">Differenz {{ $euro($summary['cash_difference']) }}</span>
            </div>
            <div class="mt-2 divide-y divide-line text-sm">
                @foreach($cash_counts as $count)
                    <div class="flex flex-wrap justify-between gap-3 py-1.5">
                        <span><span class="text-dim">{{ $count['date'] }}</span> {{ $count['name'] }}</span>
                        @if($count['counted'])
                            <span class="tabular-nums {{ abs((float) $count['difference']) >= 0.005 ? 'text-occupied' : 'text-free' }}">Differenz {{ $euro($count['difference']) }}</span>
                        @else
                            <span class="text-occupied">nicht gezählt</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Produkte --}}
    <section class="mb-6">
        <h2 class="mb-2 font-display text-lg font-semibold">Verkaufte Produkte ({{ count($products) }})</h2>
        @if($products === [])
            <p class="text-sm text-dim">Noch keine abgeschlossenen Verkäufe.</p>
        @else
            <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium">Produkt</th>
                            <th class="px-4 py-3 text-right font-medium">Menge</th>
                            <th class="px-4 py-3 text-right font-medium">Umsatz</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach($products as $product)
                            <tr>
                                <td class="px-4 py-2">{{ $product['name'] }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $product['quantity'] }}</td>
                                <td class="px-4 py-2 text-right tabular-nums whitespace-nowrap">{{ $euro($product['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

</div>
