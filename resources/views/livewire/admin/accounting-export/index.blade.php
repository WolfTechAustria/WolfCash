<div>

    @php
        use App\Support\AccountingConfig;
        use App\Support\TaxRate;

        $euro = fn ($value) => number_format((float) $value, 2, ',', '.').' €';
        $input = 'w-full rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm focus:border-accent focus:outline-none';
        $label = 'mb-1.5 block text-xs font-semibold uppercase tracking-wide text-dim';
        $days = fn (array $list) => collect($list)->map(fn ($day) => \Carbon\Carbon::parse($day)->format('d.m.Y'))->implode(', ');
        $formDatev = ($form['format'] ?? '') === AccountingConfig::DATEV;
    @endphp

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-display text-2xl font-semibold tracking-tight">Buchhaltungs-Export</h1>
            <p class="mt-1 text-sm text-dim">
                Buchungen der abgeschlossenen Tage für den Steuerberater ·
                {{ $current->name }} · {{ AccountingConfig::FORMATS[$config->format()] }}
            </p>
        </div>

        @unless($editing)
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="edit" class="rounded-full border border-line px-4 py-2 text-sm font-semibold hover:border-accent">
                    Format und Konten
                </button>
                <button
                    type="button"
                    wire:click="export"
                    wire:loading.attr="disabled"
                    wire:target="export"
                    @disabled($summary->isEmpty() || $problems !== [])
                    class="rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink disabled:opacity-50"
                >Datei herunterladen</button>
            </div>
        @endunless
    </div>

    @if(session('accountingMessage'))
        <div class="mb-4 rounded-lg border border-free/40 bg-free-soft px-4 py-2.5 text-sm text-free">{{ session('accountingMessage') }}</div>
    @endif

    @if($editing)
        <form wire:submit="save" class="mb-5 rounded-2xl border border-line bg-surface p-5">
            <h2 class="font-display text-lg font-semibold">Format und Konten – {{ $current->name }}</h2>
            <p class="mt-1 text-sm text-dim">Die Nummern sind Vorschläge. Bitte alle mit dem Steuerberater abstimmen.</p>

            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="acc-format" class="{{ $label }}">Format</label>
                    <select id="acc-format" wire:model.live="form.format" class="{{ $input }}">
                        @foreach(AccountingConfig::FORMATS as $value => $name)
                            <option value="{{ $value }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('form.format') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                </div>

                @if($formDatev)
                    @foreach(['consultant' => 'Beraternummer', 'client' => 'Mandantennummer', 'account_length' => 'Sachkontenlänge'] as $key => $name)
                        <div wire:key="acc-{{ $key }}">
                            <label for="acc-{{ $key }}" class="{{ $label }}">{{ $name }}</label>
                            <input id="acc-{{ $key }}" type="text" inputmode="numeric" wire:model="form.{{ $key }}" class="{{ $input }}">
                            @error('form.'.$key) <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                        </div>
                    @endforeach
                    <div wire:key="acc-fiscal">
                        <label for="acc-fiscal" class="{{ $label }}">Wirtschaftsjahr beginnt im</label>
                        <select id="acc-fiscal" wire:model="form.fiscal_month" class="{{ $input }}">
                            @foreach(range(1, 12) as $month)
                                <option value="{{ $month }}">{{ \Carbon\Carbon::create(2026, $month, 1)->locale('de')->translatedFormat('F') }}</option>
                            @endforeach
                        </select>
                        @error('form.fiscal_month') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                    </div>
                @else
                    <div wire:key="acc-symbol">
                        <label for="acc-symbol" class="{{ $label }}">Buchungssymbol</label>
                        <input id="acc-symbol" type="text" maxlength="4" wire:model="form.symbol" class="{{ $input }}">
                        @error('form.symbol') <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                    </div>
                @endif
            </div>

            <h3 class="mt-6 font-display font-semibold">Konten</h3>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach(AccountingConfig::ACCOUNTS as $key => $name)
                    <div wire:key="acc-account-{{ $key }}">
                        <label for="acc-account-{{ $key }}" class="{{ $label }}">{{ $name }}</label>
                        <input id="acc-account-{{ $key }}" type="text" inputmode="numeric" maxlength="9" wire:model="form.accounts.{{ $key }}" class="{{ $input }}">
                        @if($key === 'cash_difference')
                            <span class="text-xs text-dim">Leer = nicht buchen</span>
                        @endif
                        @error('form.accounts.'.$key) <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                    </div>
                @endforeach
            </div>

            <h3 class="mt-6 font-display font-semibold">Steuercodes</h3>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach(AccountingConfig::TAX_RATES as $rate)
                    <div wire:key="acc-tax-{{ $rate }}">
                        <label for="acc-tax-{{ $rate }}" class="{{ $label }}">{{ $rate }} %</label>
                        <input id="acc-tax-{{ $rate }}" type="text" inputmode="numeric" maxlength="4" wire:model="form.tax_codes.{{ $rate }}" class="{{ $input }}">
                        @error('form.tax_codes.'.$rate) <span class="text-xs text-occupied">{{ $message }}</span> @enderror
                    </div>
                @endforeach
            </div>

            @if($formDatev)
                <label class="mt-4 flex items-start gap-2 text-sm">
                    <input type="checkbox" wire:model="form.automatic_accounts" class="mt-0.5">
                    <span>Erlöskonten sind Automatikkonten <span class="text-dim">(DATEV rechnet die Steuer selbst heraus, der Steuercode bleibt bei Erlösen weg)</span></span>
                </label>
            @endif

            <div class="mt-6 flex gap-2">
                <button type="submit" class="rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-ink">Speichern</button>
                <button type="button" wire:click="cancel" class="rounded-full border border-line px-4 py-2 text-sm hover:border-accent">Abbrechen</button>
            </div>
        </form>
    @endif

    <div class="mb-5 grid gap-3 rounded-2xl border border-line bg-surface p-4 sm:grid-cols-2 xl:grid-cols-4">
        <div>
            <label for="acc-period" class="{{ $label }}">Zeitraum</label>
            <select id="acc-period" wire:model.live="period" class="{{ $input }}">
                @foreach($months as $value => $name)
                    <option value="{{ $value }}">{{ $name }}</option>
                @endforeach
                <option value="custom">Benutzerdefiniert</option>
            </select>
        </div>

        @if($period === 'custom')
            <div>
                <label for="acc-from" class="{{ $label }}">Von</label>
                <input id="acc-from" type="date" wire:model.live="dateFrom" class="{{ $input }}">
            </div>
            <div>
                <label for="acc-to" class="{{ $label }}">Bis</label>
                <input id="acc-to" type="date" wire:model.live="dateTo" class="{{ $input }}">
                <p class="mt-1 text-xs text-dim">höchstens ein Jahr</p>
            </div>
        @endif

        @if(count($clubs) > 1)
            <div>
                <label for="acc-club" class="{{ $label }}">Verein</label>
                <select id="acc-club" wire:model.live="club" class="{{ $input }}">
                    @foreach($clubs as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $current->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    @if($problems !== [])
        <div class="mb-4 rounded-xl border border-occupied/50 bg-occupied/10 p-4 text-sm">
            <p class="font-semibold text-occupied">Export noch nicht möglich</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach($problems as $problem) <li>{{ $problem }}</li> @endforeach
            </ul>
        </div>
    @endif

    @if(! $configured)
        <div class="mb-4 rounded-xl border border-accent/40 bg-accent/10 p-4 text-sm">
            Format und Konten sind noch Vorschläge. Bitte mit dem Steuerberater abstimmen und unter <strong>Format und Konten</strong> speichern.
        </div>
    @endif

    @if($report['open_days'] !== [])
        <div class="mb-4 rounded-xl border border-occupied/50 bg-occupied/10 p-4 text-sm">
            <strong class="text-occupied">Ohne Tagesabschluss, nicht enthalten:</strong> {{ $days($report['open_days']) }}
        </div>
    @endif

    @if($report['unassigned'] > 0)
        <div class="mb-4 rounded-xl border border-occupied/50 bg-occupied/10 p-4 text-sm">
            <strong class="text-occupied">Bitte prüfen:</strong>
            Bei {{ $report['unassigned'] }} {{ $report['unassigned'] === 1 ? 'Zahlung' : 'Zahlungen' }} fehlen die Artikel (z. B. Produkt gelöscht).
            @if($current->vat_liable) Ihr Umsatz ist mit 20 % gebucht. @endif
        </div>
    @endif

    <div class="overflow-x-auto rounded-2xl border border-line bg-surface">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 text-xs uppercase tracking-wide text-dim">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">Soll</th>
                    <th class="px-4 py-3 text-left font-medium">Haben</th>
                    <th class="px-4 py-3 text-right font-medium">Steuersatz</th>
                    <th class="px-4 py-3 text-right font-medium">Netto</th>
                    <th class="px-4 py-3 text-right font-medium">USt</th>
                    <th class="px-4 py-3 text-right font-medium">Brutto</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse($summary as $row)
                    <tr wire:key="acc-row-{{ $loop->index }}" class="tabular-nums">
                        @foreach(['account', 'contra'] as $side)
                            <td class="px-4 py-3">
                                <span class="font-medium">{{ $config->account($row[$side]) ?: '?' }}</span>
                                <span class="text-dim">{{ AccountingConfig::ACCOUNTS[$row[$side]] ?? $row[$side] }}</span>
                            </td>
                        @endforeach
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $row['rate'] === null ? '–' : TaxRate::label($row['rate']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['net']) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euro($row['tax']) }}</td>
                        <td class="px-4 py-3 text-right font-medium whitespace-nowrap">{{ $euro($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-dim">Keine Buchungen aus abgeschlossenen Tagen in diesem Zeitraum.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-dim">
        {{ count($report['closed_days']) }} {{ count($report['closed_days']) === 1 ? 'Tagesabschluss' : 'Tagesabschlüsse' }},
        {{ count($report['postings']) }} Buchungen. Ein negativer Betrag bucht umgekehrt.
    </p>

    @php
        $skipped = array_filter([
            'eingelöste Bons (beim Bonverkauf gebucht)' => $report['skipped']['voucher'],
            'Helfer' => $report['skipped']['helper'],
            'Auf Haus' => $report['skipped']['house'],
            'Kassendifferenzen (kein Konto eingetragen)' => $report['skipped']['cash_difference'],
        ], fn ($amount) => abs($amount) >= 0.005);
    @endphp

    @if($skipped !== [])
        <div class="mt-4 rounded-xl border border-line bg-surface p-4 text-sm">
            <h2 class="font-display font-semibold">Nicht gebucht</h2>
            <dl class="mt-1 divide-y divide-line">
                @foreach($skipped as $name => $amount)
                    <div class="flex justify-between gap-3 py-1.5">
                        <dt>{{ $name }}</dt>
                        <dd class="tabular-nums">{{ $euro($amount) }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    @if($exports->isNotEmpty())
        <div class="mt-4 rounded-xl border border-line bg-surface p-4 text-sm">
            <h2 class="font-display font-semibold">Letzte Exporte</h2>
            <ul class="mt-1 divide-y divide-line">
                @foreach($exports as $entry)
                    <li class="py-1.5"><span class="text-dim tabular-nums">{{ $entry->created_at->format('d.m.Y H:i') }}</span> {{ $entry->description }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
