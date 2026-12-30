<?php

namespace App\Livewire\Admin\Dashboard;

use App\Enums\DeviceStatus;
use App\Models\CardPayment;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Table;
use App\Services\ServerMetrics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Support\ClosingSnapshot;
use Livewire\Component;

class Index extends Component
{
    /**
     * Geräte gelten als online, wenn sie sich innerhalb dieses
     * Zeitraums gemeldet haben (Heartbeat/letzter Request).
     */
    private const DEVICE_ONLINE_MINUTES = 5;

    /**
     * Umsatzrelevante Zahlungen. Eingelöste Bons sind bereits an der
     * stationären Kassa verbucht und zählen wie in der Tagesübersicht
     * nicht doppelt.
     */
    private function revenuePayments(): Builder
    {
        return $this->clubPayments(Payment::query()->live())
            ->where('payment_method', '!=', Payment::VOUCHER);
    }

    /**
     * Vereins-Benutzer: nur vom eigenen Verein kassierte Zahlungen.
     */
    private function clubPayments(Builder $query): Builder
    {
        $club = auth()->user()?->restrictedClub();

        return $club ? $club->constrain($query, 'payments.club_id') : $query;
    }

    /**
     * Vereins-Benutzer: nur Positionen des eigenen Vereins.
     */
    private function clubItems(Builder $query): Builder
    {
        $club = auth()->user()?->restrictedClub();

        return $club ? $club->constrain($query, 'order_items.club_id') : $query;
    }

    /**
     * RKSV-Hinweise: ausgefallene Signatur, zu prüfende Start- und
     * Jahresbelege (nur Kassen der Vereine des Benutzers).
     *
     * @return array<int, array{title: string, badge: string, text: string, danger: bool}>
     */
    private function rksvAttention(): array
    {
        $user = auth()->user();

        if (! $user?->isAnyAdmin()) {
            return [];
        }

        $notes = [];
        $hours = (int) config('rksv.failure_report_hours', 48);

        $registers = \App\Models\CashRegister::query()
            ->where('status', \App\Models\CashRegister::STATUS_ACTIVE)
            ->get()
            ->filter(fn (\App\Models\CashRegister $register) => $user->canManageClub($register->club_id));

        foreach ($registers as $register) {
            if ($register->failed_since) {
                $overdue = $register->failed_since->diffInHours(now()) >= $hours;

                $notes[] = [
                    'title' => 'RKSV-Signatur ausgefallen',
                    'badge' => 'Kasse '.$register->register_id,
                    'text' => 'Seit '.$register->failed_since->format('d.m. H:i').' tragen die Belege „Sicherheitseinrichtung ausgefallen“.'
                        .($overdue ? " Länger als {$hours} Stunden: bei FinanzOnline melden." : ' Der Sammelbeleg folgt automatisch, sobald A-Trust wieder antwortet.'),
                    'danger' => true,
                ];
            }

            $toCheck = \App\Models\RksvReceipt::query()
                ->where('cash_register_id', $register->id)
                ->whereIn('type', [\App\Models\RksvReceipt::TYPE_START, \App\Models\RksvReceipt::TYPE_ANNUAL])
                ->whereNull('checked_at')
                ->get();

            foreach ($toCheck as $receipt) {
                $notes[] = [
                    'title' => $receipt->label().' prüfen',
                    'badge' => 'Kasse '.$register->register_id,
                    'text' => 'Mit der App BMF Belegcheck prüfen'.($receipt->type === \App\Models\RksvReceipt::TYPE_ANNUAL ? ', ausdrucken und aufbewahren.' : '.'),
                    'danger' => false,
                ];
            }
        }

        return $notes;
    }

    private function kpis(): array
    {
        $now = now();
        $today = today();
        $yesterday = today()->subDay();

        $revenueToday = (float) $this->revenuePayments()
            ->whereDate('created_at', $today)
            ->sum('amount');

        $paymentsToday = $this->revenuePayments()
            ->whereDate('created_at', $today)
            ->count();

        /*
         * Vergleich mit gestern bis zur selben Uhrzeit, damit der
         * Trend schon während des laufenden Betriebs aussagekräftig ist.
         */
        $revenueYesterdaySameTime = (float) $this->revenuePayments()
            ->whereBetween('created_at', [
                $yesterday,
                $yesterday->copy()->setTimeFrom($now),
            ])
            ->sum('amount');

        $user = auth()->user();

        $openOrders = Order::query()->live()
            ->visibleTo($user)
            ->where('status', Order::STATUS_OPEN);

        $openAmount = (float) $this->clubItems(OrderItem::query()->live())
            ->whereIn('order_id', (clone $openOrders)->select('id'))
            ->whereNull('paid_at')
            ->selectRaw('COALESCE(SUM((quantity - cancelled_quantity) * price), 0) AS open_amount')
            ->value('open_amount');

        $tables = Table::query()->where('is_stationary', false);

        $cancellationsToday = OrderItemCancellation::query()->whereHas('orderItem', fn ($q) => $this->clubItems($q->live()))
            ->with('orderItem:id,price')
            ->whereDate('cancelled_at', $today)
            ->get();

        return [
            'revenue_today' => round($revenueToday, 2),
            'revenue_yesterday_same_time' => round($revenueYesterdaySameTime, 2),
            'revenue_trend' => $revenueYesterdaySameTime > 0
                ? round(($revenueToday - $revenueYesterdaySameTime) / $revenueYesterdaySameTime * 100)
                : null,
            'payments_today' => $paymentsToday,
            'average_receipt' => $paymentsToday > 0
                ? round($revenueToday / $paymentsToday, 2)
                : 0,
            'orders_today' => Order::query()->live()->visibleTo($user)->whereDate('created_at', $today)->count(),
            'orders_open' => (clone $openOrders)->count(),
            'open_amount' => round(max(0, $openAmount), 2),
            'tables_total' => (clone $tables)->count(),
            'tables_occupied' => (clone $tables)->whereHas('openOrder', fn ($q) => $q->live()->visibleTo($user))->count(),
            'cancellations_count' => $cancellationsToday->count(),
            'cancellations_amount' => round($cancellationsToday->sum(
                fn (OrderItemCancellation $cancellation) =>
                    (float) ($cancellation->orderItem?->price ?? 0) * (int) $cancellation->quantity
            ), 2),
        ];
    }

    /**
     * Umsatz je Stunde des heutigen Tages, von der ersten Stunde mit
     * Umsatz (spätestens 8 Uhr) bis zur aktuellen Stunde.
     */
    private function hourlyRevenue(): array
    {
        $byHour = $this->revenuePayments()
            ->whereDate('created_at', today())
            ->get(['amount', 'created_at'])
            ->groupBy(fn (Payment $payment) => (int) $payment->created_at->format('G'))
            ->map(fn ($payments) => round((float) $payments->sum('amount'), 2));

        $currentHour = (int) now()->format('G');
        $firstHour = min(8, $byHour->keys()->min() ?? 8, $currentHour);

        $hours = [];

        for ($hour = $firstHour; $hour <= $currentHour; $hour++) {
            $hours[] = [
                'label' => sprintf('%02d', $hour),
                'value' => $byHour->get($hour, 0.0),
                'current' => $hour === $currentHour,
            ];
        }

        return $hours;
    }

    private function weeklyRevenue(): array
    {
        $start = today()->subDays(6);

        $byDay = $this->revenuePayments()
            ->where('created_at', '>=', $start)
            ->get(['amount', 'created_at'])
            ->groupBy(fn (Payment $payment) => $payment->created_at->format('Y-m-d'))
            ->map(fn ($payments) => round((float) $payments->sum('amount'), 2));

        $days = [];

        for ($date = $start->copy(); $date->lte(today()); $date->addDay()) {
            $days[] = [
                'label' => $date->locale('de')->minDayName,
                'date' => $date->format('d.m.'),
                'value' => $byDay->get($date->format('Y-m-d'), 0.0),
                'current' => $date->isToday(),
            ];
        }

        return $days;
    }

    private function paymentMethods(): array
    {
        return $this->clubPayments(Payment::query()->live())
            ->whereDate('created_at', today())
            ->select('payment_method', DB::raw('SUM(amount) AS total'), DB::raw('COUNT(*) AS count'))
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'label' => Payment::methodLabel($row->payment_method),
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->count,
                'is_voucher' => $row->payment_method === Payment::VOUCHER,
            ])
            ->all();
    }

    private function topProducts(): array
    {
        return $this->clubItems(OrderItem::query()->live())
            ->whereDate('order_items.created_at', today())
            ->join('products', 'products.id', '=', 'order_items.product_id')
            /*
             * Per Bon eingelöste Positionen wurden bereits an der
             * stationären Kassa verkauft und zählen dort.
             */
            ->whereDoesntHave(
                'payment',
                fn (Builder $query) => $query->where('payment_method', Payment::VOUCHER)
            )
            ->select(
                'products.name',
                DB::raw('SUM(order_items.quantity - order_items.cancelled_quantity) AS quantity'),
                DB::raw('SUM((order_items.quantity - order_items.cancelled_quantity) * order_items.price) AS revenue'),
            )
            ->groupBy('products.id', 'products.name')
            ->havingRaw('SUM(order_items.quantity - order_items.cancelled_quantity) > 0')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'quantity' => (int) $row->quantity,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();
    }

    /**
     * Druckjobs, die der Benutzer sehen darf. Ohne Vereinszuordnung
     * zählt die Datenbank, sonst wird je Job geprüft.
     */
    private function countPrintJobs(Builder $query): int
    {
        $user = auth()->user();

        if (! $user?->restrictedClub()) {
            return $query->count();
        }

        return $query
            ->with(['payment', 'order.items:id,order_id,club_id'])
            ->get()
            ->filter(fn (PrintJob $job) => $job->isVisibleTo($user))
            ->count();
    }

    private function operations(): array
    {
        $club = auth()->user()?->restrictedClub();
        $closingToday = DailyClosing::query()->whereDate('business_date', today())->first();

        $approvedDevices = Device::query()->where('status', DeviceStatus::Approved);

        return [
            'devices_approved' => (clone $approvedDevices)->count(),
            'devices_online' => (clone $approvedDevices)
                ->where('last_seen_at', '>=', now()->subMinutes(self::DEVICE_ONLINE_MINUTES))
                ->count(),
            'devices_pending' => Device::query()->where('status', DeviceStatus::Pending)->count(),

            /*
             * Bei SumUp abgebucht, aber weder verbucht noch erstattet:
             * muss manuell geklärt werden (z. B. im SumUp-Dashboard
             * erstatten).
             */
            'card_payments_attention' => CardPayment::query()
                ->where('status', CardPayment::STATUS_REQUIRES_ATTENTION)
                ->when($club, fn ($query) => $club->constrain($query))
                ->orderBy('created_at')
                ->get(['id', 'order_id', 'amount', 'sumup_transaction_id', 'failure_message', 'created_at']),
            'print_jobs_waiting' => $this->countPrintJobs(PrintJob::query()
                ->whereIn('status', [PrintJob::STATUS_PENDING, PrintJob::STATUS_PRINTING])
                /*
                 * Belege, die nie automatisch gedruckt werden (kein Drucker
                 * bzw. Belegdruck aus) und noch nicht nachgedruckt wurden,
                 * warten auf nichts.
                 */
                ->whereNot(fn ($query) => $query
                    ->where('type', PrintJob::TYPE_RECEIPT)
                    ->where('ready_to_print', false)
                    ->whereDoesntHave('outputs'))),
            'print_jobs_failed_today' => $this->countPrintJobs(PrintJob::query()
                ->where('status', PrintJob::STATUS_FAILED)
                ->whereDate('created_at', today())),
            'daily_closing_today' => $closingToday,
            // Vereins-Benutzer: Umsatz ihres Vereins statt der Gesamtsumme
            'daily_closing_paid' => $closingToday
                ? (float) (ClosingSnapshot::for($closingToday, auth()->user())['summary']['paid_amount'] ?? $closingToday->paid_amount)
                : null,
            'last_closing' => DailyClosing::query()
                ->latest('business_date')
                ->first(),
        ];
    }

    /**
     * Badge "Code-Stand": PHP-FPM soll geänderte Dateien neu laden.
     * Läuft im FPM-Prozess und leert damit genau dessen OPcache – wie
     * "systemctl reload php-fpm", nur ohne SSH.
     */
    /** Badge „Log-Fehler“: letzte Meldungen anzeigen (nur Admins). */
    public bool $showLogErrors = false;

    public function openLogErrors(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->showLogErrors = true;
    }

    public function closeLogErrors(): void
    {
        $this->showLogErrors = false;
    }

    public function reloadCode(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    public function render(ServerMetrics $serverMetrics)
    {
        return view('livewire.admin.dashboard.index', [
            'kpis' => $this->kpis(),
            'hourlyRevenue' => $this->hourlyRevenue(),
            'weeklyRevenue' => $this->weeklyRevenue(),
            'paymentMethods' => $this->paymentMethods(),
            'topProducts' => $this->topProducts(),
            'operations' => $this->operations(),
            // Kategorien ohne Steuersatz (zählen vorerst als 20 %)
            'missingTaxRates' => \App\Support\TaxRate::missingCategoryCount(auth()->user()),
            'rksvAttention' => $this->rksvAttention(),
            'server' => $serverMetrics->collect(),
            'updatedAt' => now(),
        ])->layout('components.layouts.app');
    }
}
