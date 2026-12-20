<?php

namespace App\Livewire\Admin\CashCounts;

use App\Models\CashCount;
use App\Models\DailyClosing;
use App\Services\CashCountService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Kassensturz je Kellner (Gerät) bzw. Kasse ohne Gerät: Wechselgeld
 * ausgeben, nach Stückelung zählen, Zählprotokoll als PDF.
 */
class Index extends Component
{
    #[Url]
    public string $date = '';

    /*
     * Popup „Wechselgeld ausgeben“
     */
    public ?string $floatKey = null;

    public string $floatAmount = '';

    /*
     * Popup „Zählen“: Stückelung (Cent) => Anzahl
     */
    public ?string $countKey = null;

    /** @var array<string, string> */
    public array $denominations = [];

    public string $note = '';

    public function mount(): void
    {
        if ($this->date === '') {
            $this->date = today()->format('Y-m-d');
        }
    }

    private function selectedDate(): Carbon
    {
        try {
            return Carbon::parse($this->date)->startOfDay();
        } catch (Throwable) {
            return today();
        }
    }

    public function previousDay(): void
    {
        $this->date = $this->selectedDate()->subDay()->format('Y-m-d');
    }

    public function nextDay(): void
    {
        $this->date = $this->selectedDate()->addDay()->format('Y-m-d');
    }

    /**
     * Nur Kassen, die der Benutzer sehen darf (Vereins-Benutzer: eigener Verein).
     *
     * @return array<string, mixed>
     */
    private function holder(string $key): array
    {
        $holder = app(CashCountService::class)->holder($key, $this->selectedDate());

        abort_unless($holder && auth()->user()->canSeeClub($holder['club_id']), 404);

        return $holder;
    }

    public function openFloat(string $key): void
    {
        $holder = $this->holder($key);

        $this->floatKey = $key;
        $this->floatAmount = $holder['float'] > 0 ? number_format($holder['float'], 2, '.', '') : '';
        $this->resetErrorBag();
    }

    public function saveFloat(CashCountService $service): void
    {
        if (! $this->floatKey) {
            return;
        }

        $this->holder($this->floatKey);

        $amount = str_replace(',', '.', trim($this->floatAmount));

        if (! is_numeric($amount) || (float) $amount < 0) {
            $this->addError('floatAmount', 'Bitte einen Betrag angeben.');

            return;
        }

        try {
            $service->issueFloat($this->floatKey, $this->selectedDate(), (float) $amount, auth()->user());
        } catch (RuntimeException $exception) {
            $this->addError('floatAmount', $exception->getMessage());

            return;
        }

        $this->floatKey = null;
    }

    public function openCount(string $key): void
    {
        $this->holder($key);

        $this->countKey = $key;
        $this->denominations = [];
        $this->note = '';
        $this->resetErrorBag();
    }

    public function closeModals(): void
    {
        $this->floatKey = null;
        $this->countKey = null;
    }

    public function getCountedTotalProperty(): float
    {
        return CashCount::sumDenominations($this->denominations);
    }

    public function saveCount(CashCountService $service): void
    {
        if (! $this->countKey) {
            return;
        }

        $this->holder($this->countKey);

        try {
            $count = $service->count(
                $this->countKey,
                $this->selectedDate(),
                $this->denominations,
                $this->note,
                auth()->user()
            );
        } catch (RuntimeException $exception) {
            $this->addError('count', $exception->getMessage());

            return;
        }

        $this->countKey = null;

        session()->flash('success', sprintf(
            'Kassensturz %s gespeichert: Differenz %s €.',
            $count->holder_name,
            number_format((float) $count->difference, 2, ',', '.')
        ));
    }

    public function downloadPdf(int $countId): StreamedResponse
    {
        $count = CashCount::query()->with(['countedByUser', 'openedByUser'])->findOrFail($countId);

        abort_unless($count->isCounted() && auth()->user()->canSeeClub($count->club_id), 404);

        $pdf = Pdf::loadView('admin.cash-counts.pdf', [
            'count' => $count,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print($pdf->output()),
            'kassensturz-'.$count->business_date->format('Y-m-d').'-'.$count->id.'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public function render()
    {
        $date = $this->selectedDate();

        $holders = app(CashCountService::class)->holders($date, auth()->user(), withDevices: true);

        return view('livewire.admin.cash-counts.index', [
            'selectedDate' => $date,
            'holders' => $holders,
            'closed' => DailyClosing::query()->whereDate('business_date', $date)->exists(),
            'countHolder' => $this->countKey ? $holders->firstWhere('key', $this->countKey) : null,
            'floatHolder' => $this->floatKey ? $holders->firstWhere('key', $this->floatKey) : null,
        ])->layout('components.layouts.app');
    }
}
