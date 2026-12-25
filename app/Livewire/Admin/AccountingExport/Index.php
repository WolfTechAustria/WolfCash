<?php

namespace App\Livewire\Admin\AccountingExport;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Services\Accounting\AccountingFile;
use App\Services\Accounting\AccountingPostings;
use App\Services\ActivityLogger;
use App\Support\AccountingConfig;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Buchhaltungs-Export für den Steuerberater (BMD oder DATEV) samt
 * Kontenzuordnung je Verein.
 */
class Index extends Component
{
    use ClubAdminOnly;

    /** Monat (JJJJ-MM) oder custom */
    #[Url]
    public string $period = '';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    #[Url]
    public string $club = '';

    public bool $editing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** Format, dessen Vorschläge gerade im Formular stehen */
    public string $presetFormat = AccountingConfig::BMD;

    public function mount(): void
    {
        $month = today()->startOfMonth()->subMonth();

        $this->period = $this->period ?: today()->format('Y-m');
        $this->dateFrom = $this->dateFrom ?: $month->format('Y-m-d');
        $this->dateTo = $this->dateTo ?: $month->endOfMonth()->format('Y-m-d');
    }

    public function updatedClub(): void
    {
        $this->cancel();
    }

    public function edit(): void
    {
        $this->resetValidation();
        $this->form = AccountingConfig::for($this->selectedClub())->values;
        $this->presetFormat = $this->form['format'];
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetValidation();
        $this->reset(['editing', 'form']);
    }

    /** Unveränderte Vorschläge an das neue Format anpassen, Eigenes behalten. */
    public function updatedFormFormat(string $format): void
    {
        if (! isset(AccountingConfig::FORMATS[$format])) {
            return;
        }

        $old = AccountingConfig::defaults($this->presetFormat);
        $new = AccountingConfig::defaults($format);

        foreach (['accounts', 'tax_codes'] as $group) {
            foreach ($new[$group] as $key => $value) {
                if (($this->form[$group][$key] ?? '') === $old[$group][$key]) {
                    $this->form[$group][$key] = $value;
                }
            }
        }

        $this->presetFormat = $format;
    }

    public function save(ActivityLogger $logger): void
    {
        $club = $this->selectedClub();
        $datev = ($this->form['format'] ?? '') === AccountingConfig::DATEV;

        $rules = [
            'form.format' => ['required', Rule::in(array_keys(AccountingConfig::FORMATS))],
            'form.symbol' => ['required', 'regex:/^[A-Za-z0-9]{1,4}$/'],
            'form.automatic_accounts' => ['boolean'],
            'form.consultant' => [$datev ? 'required' : 'nullable', 'integer', 'between:1001,9999999'],
            'form.client' => [$datev ? 'required' : 'nullable', 'integer', 'between:1,99999'],
            'form.account_length' => ['required', 'integer', 'between:4,8'],
            'form.fiscal_month' => ['required', 'integer', 'between:1,12'],
        ];

        $attributes = [
            'form.format' => 'Format',
            'form.symbol' => 'Buchungssymbol',
            'form.consultant' => 'Beraternummer',
            'form.client' => 'Mandantennummer',
            'form.account_length' => 'Sachkontenlänge',
            'form.fiscal_month' => 'Beginn des Wirtschaftsjahres',
        ];

        foreach (AccountingConfig::ACCOUNTS as $key => $label) {
            $rules['form.accounts.'.$key] = [
                'nullable',
                $datev ? 'digits:'.(int) ($this->form['account_length'] ?? 4) : 'digits_between:3,9',
                'not_regex:/^0+$/',
            ];
            $attributes['form.accounts.'.$key] = $label;
        }

        foreach (AccountingConfig::TAX_RATES as $rate) {
            $rules['form.tax_codes.'.$rate] = ['nullable', 'digits_between:1,4'];
            $attributes['form.tax_codes.'.$rate] = 'Steuercode '.$rate.' %';
        }

        $data = $this->validate($rules, [], $attributes)['form'];

        $strings = fn (array $values): array => array_map(fn ($value) => trim((string) $value), $values);

        $club->update(['accounting' => [
            'format' => $data['format'],
            'accounts' => $strings($data['accounts']),
            'tax_codes' => $strings($data['tax_codes']),
            'automatic_accounts' => (bool) $data['automatic_accounts'],
            'symbol' => strtoupper($data['symbol']),
            'consultant' => (string) ($data['consultant'] ?? ''),
            'client' => (string) ($data['client'] ?? ''),
            'account_length' => (int) $data['account_length'],
            'fiscal_month' => (int) $data['fiscal_month'],
        ]]);

        $logger->log(ActivityLog::ACCOUNTING, 'Buchhaltungs-Export: Konten für '.$club->name.' geändert', $club);

        $this->cancel();
        session()->flash('accountingMessage', 'Einstellungen gespeichert.');
    }

    public function export(AccountingPostings $postings, ActivityLogger $logger): ?StreamedResponse
    {
        $club = $this->selectedClub();
        $config = AccountingConfig::for($club);
        [$from, $to] = $this->range();
        $rows = $postings->build($club, $from, $to, $config)['postings'];

        // Die Seite zeigt den Grund bereits an
        if ($rows === [] || AccountingFile::problems($config, $rows, $from, $to) !== []) {
            return null;
        }

        $content = AccountingFile::render($config, $rows, $from, $to);

        $logger->log(
            ActivityLog::ACCOUNTING,
            sprintf(
                'Buchhaltungs-Export %s: %s, %s–%s, %d Buchungen',
                AccountingConfig::FORMATS[$config->format()],
                $club->name,
                $from->format('d.m.Y'),
                $to->format('d.m.Y'),
                count($rows),
            ),
            $club,
            ['export' => true, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
        );

        return response()->streamDownload(
            fn () => print($content),
            AccountingFile::filename($config, $club, $from, $to),
            ['Content-Type' => 'text/csv; charset=windows-1252'],
        );
    }

    /** @return array<int, Club> Vereine, die der Benutzer verwalten darf */
    private function clubs(): array
    {
        return Club::ordered()->filter(fn (Club $club) => auth()->user()->canManageClub($club))->values()->all();
    }

    private function selectedClub(): Club
    {
        $clubs = collect($this->clubs());
        $club = $clubs->firstWhere('id', (int) $this->club) ?? $clubs->first();

        abort_unless($club !== null, 403);

        return $club;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(): array
    {
        if ($this->period === 'custom') {
            $from = $this->parseDate($this->dateFrom);
            $to = $this->parseDate($this->dateTo);

            if ($from->gt($to)) {
                [$from, $to] = [$to, $from];
            }

            $last = $from->copy()->addYear()->subDay();

            return [$from, $to->gt($last) ? $last : $to];
        }

        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->period)
            ? Carbon::parse($this->period.'-01')
            : today()->startOfMonth();

        return [$month, $month->copy()->endOfMonth()->startOfDay()];
    }

    private function parseDate(string $date): Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }

    public function render(AccountingPostings $postings)
    {
        $club = $this->selectedClub();
        $config = AccountingConfig::for($club);
        [$from, $to] = $this->range();
        $report = $postings->build($club, $from, $to, $config);

        $months = [];

        for ($i = 0; $i < 18; $i++) {
            $month = today()->startOfMonth()->subMonths($i);
            $months[$month->format('Y-m')] = $month->locale('de')->translatedFormat('F Y');
        }

        // Summen je Buchungssatz über den ganzen Zeitraum
        $summary = collect($report['postings'])
            ->groupBy(fn (array $row) => $row['account'].'|'.$row['contra'].'|'.($row['rate'] ?? 'none'))
            ->map(fn ($rows) => [
                'account' => $rows[0]['account'],
                'contra' => $rows[0]['contra'],
                'rate' => $rows[0]['rate'],
                'amount' => round($rows->sum('amount'), 2),
                'net' => round($rows->sum('net'), 2),
                'tax' => round($rows->sum('tax'), 2),
            ])
            ->values();

        return view('livewire.admin.accounting-export.index', [
            'clubs' => $this->clubs(),
            'current' => $club,
            'config' => $config,
            'configured' => $club->accounting !== null,
            'from' => $from,
            'to' => $to,
            'months' => $months,
            'report' => $report,
            'summary' => $summary,
            'problems' => AccountingFile::problems($config, $report['postings'], $from, $to),
            'exports' => ActivityLog::query()
                ->where('event', ActivityLog::ACCOUNTING)
                ->where('subject_type', $club->getMorphClass())
                ->where('subject_id', $club->id)
                // nur Exporte haben Eigenschaften, Kontenänderungen nicht
                ->whereNotNull('properties')
                ->latest('id')
                ->limit(5)
                ->get(),
        ])->layout('components.layouts.app');
    }
}
