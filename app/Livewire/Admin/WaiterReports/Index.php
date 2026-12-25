<?php

namespace App\Livewire\Admin\WaiterReports;

use App\Models\Club;
use App\Models\Event;
use App\Services\WaiterReport;
use App\Services\WaiterReportExcel;
use App\Support\Features;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Endauswertung je Kellner für einen Tag, eine Veranstaltung oder einen
 * freien Zeitraum. Vereins-Benutzer sehen nur ihren Verein.
 */
class Index extends Component
{
    /** Alle Zahlungen des Zeitraums werden geladen, daher begrenzt. */
    public const MAX_DAYS = 31;

    /** today, yesterday, custom oder event-{id} */
    #[Url]
    public string $period = 'today';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    #[Url]
    public string $club = '';

    /** Aufgeklappter Kellner */
    public string $open = '';

    public function mount(): void
    {
        $this->dateFrom = $this->dateFrom ?: today()->format('Y-m-d');
        $this->dateTo = $this->dateTo ?: today()->format('Y-m-d');
    }

    public function updatedPeriod(): void
    {
        // Eigenen Zeitraum mit dem bisher gewählten beginnen
        if ($this->period !== 'custom') {
            [$from, $to] = $this->range();
            $this->dateFrom = $from->format('Y-m-d');
            $this->dateTo = $to->format('Y-m-d');
        }
    }

    public function toggle(string $key): void
    {
        $this->open = $this->open === $key ? '' : $key;
    }

    public function exportExcel(WaiterReportExcel $excel): StreamedResponse
    {
        [$from, $to] = $this->range();
        $club = $this->selectedClub();
        $content = $excel->render($from, $to, $club);

        return response()->streamDownload(
            fn () => print($content),
            $excel->filename($from, $to, $club),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function selectedClub(): ?Club
    {
        if ($restricted = auth()->user()?->restrictedClub()) {
            return $restricted;
        }

        return $this->club !== '' && Club::ordered()->contains('id', (int) $this->club)
            ? Club::resolve($this->club)
            : null;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(): array
    {
        if (str_starts_with($this->period, 'event-') && Features::enabled(Features::EVENTS)) {
            $event = Event::query()->find((int) substr($this->period, 6));

            if ($event) {
                return $this->limit(Carbon::parse($event->starts_on), Carbon::parse($event->ends_on));
            }
        }

        return match ($this->period) {
            'yesterday' => [Carbon::yesterday(), Carbon::yesterday()],
            'custom' => $this->limit($this->parseDate($this->dateFrom), $this->parseDate($this->dateTo)),
            default => [Carbon::today(), Carbon::today()],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function limit(Carbon $from, Carbon $to): array
    {
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $last = $from->copy()->addDays(self::MAX_DAYS - 1);

        return [$from, $to->gt($last) ? $last : $to];
    }

    private function parseDate(string $date): Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }

    /**
     * @return Collection<int, Event>
     */
    private function events(): Collection
    {
        return Features::enabled(Features::EVENTS)
            ? Event::query()->orderByDesc('starts_on')->limit(20)->get()
            : collect();
    }

    public function render(WaiterReport $report)
    {
        [$from, $to] = $this->range();
        $restricted = auth()->user()?->restrictedClub();

        return view('livewire.admin.waiter-reports.index', [
            ...$report->build($from, $to, $this->selectedClub()),
            'from' => $from,
            'to' => $to,
            'maxDays' => self::MAX_DAYS,
            'events' => $this->events(),
            'clubs' => ! $restricted && Club::isMulti() ? Club::ordered() : collect(),
            'restrictedClub' => $restricted,
        ])->layout('components.layouts.app');
    }
}
