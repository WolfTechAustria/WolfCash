<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\CashCount;
use App\Models\CashSkim;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kassensturz je Kellner (Gerät) bzw. Kasse ohne Gerät (Benutzer).
 *
 * Ein Zeitraum beginnt mit dem Tag bzw. nach der letzten Zählung und
 * endet mit der nächsten Zählung. Soll = Wechselgeld + Barzahlungen im
 * Zeitraum (inkl. Pfand, abzüglich Pfand-Auszahlungen) − Abschöpfungen.
 */
class CashCountService
{
    /** Bis zu dieser Uhrzeit zählt offenes Bargeld vom Vortag beim Hinweis mit. */
    private const NIGHT_ENDS_AT_HOUR = 6;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    /**
     * Kellner/Kassen des Tages mit offenem Zeitraum und erledigten Zählungen.
     *
     * @return Collection<int, array{key: string, name: string, club_id: int, device_id: ?int, user_id: ?int, open: ?CashCount, float: float, cash_sales: float, skimmed: float, expected: float, counts: Collection<int, CashCount>}>
     */
    public function holders(CarbonInterface $date, ?User $viewer = null, bool $withDevices = false): Collection
    {
        $date = Carbon::parse($date)->startOfDay();

        $keys = Payment::query()->live()
            ->whereDate('created_at', $date)
            ->where('payment_method', Payment::CASH)
            ->where(fn ($q) => $q->whereNotNull('device_id')->orWhereNotNull('user_id'))
            ->get(['device_id', 'user_id'])
            ->toBase()
            ->map(fn (Payment $payment) => $this->key($payment->device_id, $payment->user_id));

        $counts = CashCount::query()
            ->with('skims.createdByUser')
            ->whereDate('business_date', $date)
            ->orderBy('opened_at')
            ->get();

        // Freigegebene Geräte immer, damit vorab Wechselgeld ausgegeben werden kann
        $devices = $withDevices
            ? Device::query()->where('status', DeviceStatus::Approved)->pluck('id')->map(fn (int $id) => $this->key($id, null))
            : collect();

        $keys = $keys
            ->merge($devices)
            ->merge($counts->toBase()->map(fn (CashCount $count) => $this->key($count->device_id, $count->user_id)))
            ->unique()
            ->values();

        return $keys
            ->map(fn (string $key) => $this->holder($key, $date, $counts))
            ->filter()
            ->filter(fn (array $holder) => self::visibleTo($holder, $viewer))
            ->map(fn (array $holder) => $viewer?->restrictedClub() ? [
                ...$holder,
                'counts' => $holder['counts']->filter(fn (CashCount $count) => $viewer->canSeeClub($count->club_id))->values(),
                'card_tips' => $this->cardTips($holder['device_id'], $holder['user_id'], $date, $viewer->restrictedClub()),
            ] : $holder)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Vereins-Benutzer sehen eine Kasse nur, wenn im laufenden Zeitraum
     * ausschließlich ihr Verein damit kassiert hat.
     *
     * @param  array<string, mixed>  $holder
     */
    public static function visibleTo(array $holder, ?User $viewer): bool
    {
        return ! $viewer || collect($holder['club_ids'])->every(fn (int $id) => $viewer->canSeeClub($id));
    }

    /**
     * @param  Collection<int, CashCount>|null  $counts
     * @return array<string, mixed>|null
     */
    public function holder(string $key, CarbonInterface $date, ?Collection $counts = null): ?array
    {
        [$deviceId, $userId] = $this->parseKey($key);

        if ($deviceId === null && $userId === null) {
            return null;
        }

        $date = Carbon::parse($date)->startOfDay();

        $counts ??= CashCount::query()->with('skims')->whereDate('business_date', $date)->orderBy('opened_at')->get();

        $own = $counts
            ->filter(fn (CashCount $count) => $this->key($count->device_id, $count->user_id) === $key)
            ->values();

        $open = $own->first(fn (CashCount $count) => ! $count->isCounted());
        $start = $this->periodStart($own, $date);

        $cashSales = $this->cashSales($deviceId, $userId, $date, $start);
        $float = (float) ($open?->opening_float ?? 0);
        $skimmed = $open?->skimmedAmount() ?? 0.0;

        [$name, $clubId] = $this->describe($deviceId, $userId, $open ?? $own->last(), $date);

        // Wer tatsächlich kassiert hat, geht vor der Einstellung des Geräts
        $clubIds = $this->collectingClubs($deviceId, $userId, $date, $start) ?: [$clubId];
        $clubId = count($clubIds) === 1 ? $clubIds[0] : $clubId;

        return [
            'key' => $key,
            'name' => $name,
            'club_id' => $clubId,
            'club_ids' => $clubIds,
            'device_id' => $deviceId,
            'user_id' => $userId,
            'open' => $open,
            'float' => round($float, 2),
            'cash_sales' => $cashSales,
            'skimmed' => $skimmed,
            'expected' => round($float + $cashSales - $skimmed, 2),
            // Kartentrinkgeld des ganzen Tages: an den Kellner auszuzahlen
            'card_tips' => $this->cardTips($deviceId, $userId, $date),
            'counts' => $own->filter(fn (CashCount $count) => $count->isCounted())->values(),
        ];
    }

    /**
     * Wechselgeld für den laufenden Zeitraum ausgeben (bzw. korrigieren).
     */
    public function issueFloat(string $key, CarbonInterface $date, float $amount, ?User $user): CashCount
    {
        $this->assertOpen($date);

        if ($amount < 0) {
            throw new RuntimeException('Das Wechselgeld darf nicht negativ sein.');
        }

        return DB::transaction(function () use ($key, $date, $amount, $user): CashCount {
            $count = $this->openCount($key, $date, $user);
            $count->update(['opening_float' => round($amount, 2)]);

            $this->activityLogger->log(
                ActivityLog::CASH_FLOAT_ISSUED,
                sprintf('Wechselgeld %s €: %s', number_format($amount, 2, ',', '.'), $count->holder_name),
                $count,
                ['amount' => round($amount, 2)],
            );

            return $count;
        });
    }

    /**
     * Abschöpfung buchen: Der Kellner gibt Bargeld ab, das Soll sinkt.
     */
    public function skim(string $key, CarbonInterface $date, float $amount, ?User $user): CashSkim
    {
        $this->assertOpen($date);

        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new RuntimeException('Bitte einen Betrag größer als 0 angeben.');
        }

        return DB::transaction(function () use ($key, $date, $amount, $user): CashSkim {
            $count = $this->openCount($key, $date, $user);
            // erst nach der Sperre: zweimal Speichern darf nicht doppelt abziehen
            $expected = (float) $this->holder($key, $date)['expected'];

            if ($amount > $expected + 0.004) {
                throw new RuntimeException(sprintf(
                    'Laut System sind höchstens %s € vorhanden.',
                    number_format(max(0, $expected), 2, ',', '.')
                ));
            }

            $skim = $count->skims()->create(['amount' => $amount, 'created_by' => $user?->id]);

            $this->activityLogger->log(
                ActivityLog::CASH_SKIMMED,
                sprintf('Abschöpfung %s €: %s', number_format($amount, 2, ',', '.'), $count->holder_name),
                $count,
                ['amount' => $amount],
            );

            // Wird das Limit später wieder erreicht, sofort hinweisen
            Cache::forget(self::snoozeKey($key));

            return $skim;
        });
    }

    /**
     * Falsch gebuchte Abschöpfung zurücknehmen, solange nicht gezählt wurde.
     */
    public function cancelSkim(CashSkim $skim): void
    {
        DB::transaction(function () use ($skim): void {
            $count = CashCount::query()->lockForUpdate()->findOrFail($skim->cash_count_id);

            $this->assertOpen($count->business_date);

            if ($count->isCounted()) {
                throw new RuntimeException('Dieser Zeitraum ist bereits gezählt.');
            }

            // Zweiter Klick: schon zurückgenommen
            if (! CashSkim::query()->whereKey($skim->id)->delete()) {
                return;
            }

            $this->activityLogger->log(
                ActivityLog::CASH_SKIMMED,
                sprintf('Abschöpfung zurückgenommen %s €: %s', number_format((float) $skim->amount, 2, ',', '.'), $count->holder_name),
                $count,
                ['amount' => -(float) $skim->amount],
            );
        });
    }

    /**
     * Bargeld in der Geldtasche, wenn abgeschöpft werden soll, sonst null.
     *
     * Kassenstürze gelten je Kalendertag. Damit das Limit bei einem Fest
     * über Mitternacht nicht von vorne beginnt, zählt nachts auch der noch
     * nicht gezählte und nicht abgeschlossene Vortag.
     */
    public function skimDue(string $key): ?float
    {
        $limit = Setting::cashSkimLimit();

        if ($limit <= 0 || ! Features::enabled(Features::CASH_COUNTS)) {
            return null;
        }

        $amount = (float) ($this->holder($key, today())['expected'] ?? 0);

        if (now()->hour < self::NIGHT_ENDS_AT_HOUR) {
            $yesterday = today()->subDay();

            if (! DailyClosing::query()->whereDate('business_date', $yesterday)->exists()) {
                $amount += (float) ($this->holder($key, $yesterday)['expected'] ?? 0);
            }
        }

        return $amount >= $limit ? round($amount, 2) : null;
    }

    /** Cache-Schlüssel für „Später erinnern“. */
    public static function snoozeKey(string $key): string
    {
        return 'cash-skim-snooze:'.$key;
    }

    /**
     * Zählung abschließen: Ist nach Stückelung gegen Soll.
     *
     * @param  array<int|string, int|string|null>  $denominations  Cent => Anzahl
     */
    public function count(string $key, CarbonInterface $date, array $denominations, ?string $note, ?User $user): CashCount
    {
        $this->assertOpen($date);

        $clean = [];

        foreach (CashCount::DENOMINATIONS as $value) {
            $quantity = max(0, (int) ($denominations[$value] ?? 0));

            if ($quantity > 0) {
                $clean[(string) $value] = $quantity;
            }
        }

        return DB::transaction(function () use ($key, $date, $clean, $note, $user): CashCount {
            $count = $this->openCount($key, $date, $user);
            $holder = $this->holder($key, $date);

            $counted = CashCount::sumDenominations($clean);
            $expected = (float) $holder['expected'];

            $count->update([
                'club_id' => Club::normalizeId($holder['club_id']),
                'counted_at' => now(),
                'counted_by' => $user?->id,
                'denominations' => $clean,
                'cash_sales' => $holder['cash_sales'],
                'expected_amount' => $expected,
                'counted_amount' => $counted,
                'difference' => round($counted - $expected, 2),
                'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
            ]);

            $this->activityLogger->log(
                ActivityLog::CASH_COUNTED,
                sprintf(
                    'Kassensturz %s: Soll %s €, Ist %s €, Differenz %s €',
                    $count->holder_name,
                    number_format($expected, 2, ',', '.'),
                    number_format($counted, 2, ',', '.'),
                    number_format($counted - $expected, 2, ',', '.')
                ),
                $count,
                [
                    'expected' => $expected,
                    'counted' => $counted,
                    'difference' => round($counted - $expected, 2),
                ],
            );

            return $count->fresh();
        });
    }

    /**
     * Zählungen des Tages für den Abschluss-Snapshot.
     *
     * @return list<array<string, mixed>>
     */
    public function snapshot(CarbonInterface $date): array
    {
        return $this->holders($date)
            ->flatMap(function (array $holder) {
                $rows = $holder['counts']->map(fn (CashCount $count) => [
                    'id' => $count->id,
                    'name' => $holder['name'],
                    'club_id' => Club::resolveId($count->club_id),
                    'counted' => true,
                    'opening_float' => (float) $count->opening_float,
                    'cash_sales' => (float) $count->cash_sales,
                    'skimmed_amount' => $count->skimmedAmount(),
                    'expected_amount' => (float) $count->expected_amount,
                    'counted_amount' => (float) $count->counted_amount,
                    'difference' => (float) $count->difference,
                    'note' => $count->note,
                    'counted_at' => $count->counted_at?->toIso8601String(),
                ]);

                // Noch nicht gezählt, aber Bargeld bzw. Wechselgeld vorhanden
                if ($holder['expected'] > 0.004 || $holder['open']) {
                    $rows->push([
                        'id' => $holder['open']?->id,
                        'name' => $holder['name'],
                        'club_id' => $holder['club_id'],
                        'counted' => false,
                        'opening_float' => $holder['float'],
                        'cash_sales' => $holder['cash_sales'],
                        'skimmed_amount' => $holder['skimmed'],
                        'expected_amount' => $holder['expected'],
                        'counted_amount' => null,
                        'difference' => 0.0,
                        'note' => null,
                        'counted_at' => null,
                    ]);
                }

                return $rows;
            })
            ->values()
            ->all();
    }

    public function key(?int $deviceId, ?int $userId): string
    {
        return $deviceId !== null ? 'd'.$deviceId : 'u'.(int) $userId;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function parseKey(string $key): array
    {
        if (preg_match('/^d(\d+)$/', $key, $m)) {
            return [(int) $m[1], null];
        }

        if (preg_match('/^u(\d+)$/', $key, $m) && (int) $m[1] > 0) {
            return [null, (int) $m[1]];
        }

        return [null, null];
    }

    /**
     * @param  Collection<int, CashCount>  $own
     */
    private function periodStart(Collection $own, Carbon $date): ?Carbon
    {
        $last = $own
            ->filter(fn (CashCount $count) => $count->isCounted())
            ->sortBy('counted_at')
            ->last();

        return $last?->counted_at;
    }

    private function cashSales(?int $deviceId, ?int $userId, Carbon $date, ?Carbon $after): float
    {
        return round((float) Payment::query()->live()
            ->whereDate('created_at', $date)
            ->where('payment_method', Payment::CASH)
            ->when(
                $deviceId !== null,
                fn ($q) => $q->where('device_id', $deviceId),
                fn ($q) => $q->whereNull('device_id')->where('user_id', $userId)
            )
            ->when($after, fn ($q) => $q->where('created_at', '>', $after))
            ->sum('amount'), 2);
    }

    /**
     * Kartentrinkgeld des Tages (an den Kellner auszuzahlen).
     */
    private function cardTips(?int $deviceId, ?int $userId, CarbonInterface $date, ?Club $club = null): float
    {
        return round((float) Payment::query()->live()
            ->when($club, fn ($query) => $club->constrain($query))
            ->whereDate('created_at', $date)
            ->where('tip_amount', '>', 0)
            ->when(
                $deviceId !== null,
                fn ($query) => $query->where('device_id', $deviceId),
                fn ($query) => $query->whereNull('device_id')->where('user_id', $userId)
            )
            ->sum('tip_amount'), 2);
    }

    /**
     * Vereine, für die in diesem Zeitraum bar kassiert wurde.
     *
     * @return list<int>
     */
    private function collectingClubs(?int $deviceId, ?int $userId, Carbon $date, ?Carbon $after): array
    {
        return Payment::query()->live()
            ->whereDate('created_at', $date)
            ->where('payment_method', Payment::CASH)
            ->when(
                $deviceId !== null,
                fn ($q) => $q->where('device_id', $deviceId),
                fn ($q) => $q->whereNull('device_id')->where('user_id', $userId)
            )
            ->when($after, fn ($q) => $q->where('created_at', '>', $after))
            ->distinct()
            ->pluck('club_id')
            ->map(fn ($id) => Club::resolveId($id))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Name und Verein, solange noch nichts kassiert wurde. Heute zählt
     * bei einer eigenen Veranstaltung der kassierende Verein.
     *
     * @return array{0: string, 1: int}
     */
    private function describe(?int $deviceId, ?int $userId, ?CashCount $fallback, CarbonInterface $date): array
    {
        $club = fn (?int $configured): int => Club::resolveId(match (true) {
            $fallback !== null && ! $fallback->isCounted() => $fallback->club_id,
            Carbon::parse($date)->isToday() => Club::collectorId($configured),
            default => $configured,
        });

        if ($deviceId !== null) {
            $device = Device::withTrashed()->find($deviceId);

            return [
                $device?->name ?? $fallback?->holder_name ?? 'Gerät #'.$deviceId,
                $club($device?->club_id ?? $fallback?->club_id),
            ];
        }

        $user = User::query()->find($userId);

        return [
            ($user?->name ?? $fallback?->holder_name ?? 'Benutzer #'.$userId).' (ohne Gerät)',
            $club($user?->club_id ?? $fallback?->club_id),
        ];
    }

    private function openCount(string $key, CarbonInterface $date, ?User $user): CashCount
    {
        [$deviceId, $userId] = $this->parseKey($key);

        if ($deviceId === null && $userId === null) {
            throw new RuntimeException('Unbekannte Kasse.');
        }

        $existing = CashCount::query()
            ->whereDate('business_date', $date)
            ->where('device_id', $deviceId)
            ->where('user_id', $userId)
            ->whereNull('counted_at')
            ->lockForUpdate()
            ->first();

        if ($existing) {
            return $existing;
        }

        [$name, $clubId] = $this->describe($deviceId, $userId, null, $date);

        return CashCount::create([
            'business_date' => Carbon::parse($date)->toDateString(),
            'device_id' => $deviceId,
            'user_id' => $userId,
            'holder_name' => $name,
            'club_id' => Club::normalizeId($clubId),
            'opening_float' => 0,
            'opened_at' => now(),
            'opened_by' => $user?->id,
        ]);
    }

    private function assertOpen(CarbonInterface $date): void
    {
        if (DailyClosing::query()->whereDate('business_date', $date)->exists()) {
            throw new RuntimeException('Dieser Geschäftstag ist bereits abgeschlossen.');
        }
    }
}
