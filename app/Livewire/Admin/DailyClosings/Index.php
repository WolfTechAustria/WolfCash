<?php

namespace App\Livewire\Admin\DailyClosings;

use App\Models\DailyClosing;
use App\Support\ClosingSnapshot;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $year = '';

    public function mount(): void
    {
        if ($this->year === '') {
            $this->year = now()->format('Y');
        }
    }

    public function updatedYear(): void
    {
        $this->resetPage();
    }

    public function getClosingsProperty()
    {
        return DailyClosing::query()
            ->with('closedByUser')
            ->when(
                $this->year !== 'all',
                fn ($query) => $query->whereYear(
                    'business_date',
                    (int) $this->year
                )
            )
            ->latest('business_date')
            ->paginate(25)
            ->through(fn (DailyClosing $closing) => $this->scoped($closing));
    }

    /**
     * Vereins-Benutzer: Kennzahlen ihres Vereins statt der Gesamtsummen
     * (nur zur Anzeige, wird nicht gespeichert).
     */
    private function scoped(DailyClosing $closing): DailyClosing
    {
        $club = auth()->user()?->restrictedClub();

        if (! $club) {
            return $closing;
        }

        $summary = ClosingSnapshot::forClub($closing->snapshot ?? [], $club)['summary'] ?? [];

        foreach (['orders_total', 'paid_amount', 'cash_amount', 'card_amount', 'cancelled_amount'] as $key) {
            $closing->setAttribute($key, $summary[$key] ?? 0);
        }

        return $closing;
    }

    public function getSummaryProperty(): array
    {
        $query = DailyClosing::query()
            ->when(
                $this->year !== 'all',
                fn ($query) => $query->whereYear(
                    'business_date',
                    (int) $this->year
                )
            );

        if (auth()->user()?->restrictedClub()) {
            $closings = $query->get()->map(fn (DailyClosing $closing) => $this->scoped($closing));

            return [
                'count' => $closings->count(),
                'paid_amount' => round((float) $closings->sum('paid_amount'), 2),
                'cash_amount' => round((float) $closings->sum('cash_amount'), 2),
                'card_amount' => round((float) $closings->sum('card_amount'), 2),
                'cancelled_amount' => round((float) $closings->sum('cancelled_amount'), 2),
            ];
        }

        return [
            'count' => (clone $query)->count(),

            'paid_amount' => round(
                (float) (clone $query)->sum('paid_amount'),
                2
            ),

            'cash_amount' => round(
                (float) (clone $query)->sum('cash_amount'),
                2
            ),

            'card_amount' => round(
                (float) (clone $query)->sum('card_amount'),
                2
            ),

            'cancelled_amount' => round(
                (float) (clone $query)->sum('cancelled_amount'),
                2
            ),
        ];
    }

    public function render()
    {
        $firstYear = DailyClosing::query()
            ->min('business_date');

        $startYear = $firstYear
            ? (int) date('Y', strtotime($firstYear))
            : (int) now()->format('Y');

        $currentYear = (int) now()->format('Y');

        return view(
            'livewire.admin.daily-closings.index',
            [
                'closings' => $this->closings,
                'summary' => $this->summary,
                'years' => range(
                    $currentYear,
                    $startYear
                ),
            ]
        )->layout('components.layouts.app');
    }
}
