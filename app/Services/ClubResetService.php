<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Enums\DeviceStatus;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Setzt nur die Daten eines Vereins zurück. Gemeinsames (Tische,
 * Drucker, Einstellungen, Protokoll, Veranstaltungen) bleibt.
 *
 * Umsätze werden tageweise gelöscht und nur an Tagen, an denen allein
 * dieser Verein beteiligt war: An gemeinsamen Tagen gehören
 * Bestellungen, Tagesabschluss und Verrechnung zusammen, und kein
 * Verein darf dem anderen die Abrechnung verändern.
 */
class ClubResetService
{
    public const CATEGORIES = [
        SystemResetService::CATEGORY_SALES,
        SystemResetService::CATEGORY_MENU,
        SystemResetService::CATEGORY_PRODUCTS,
        SystemResetService::CATEGORY_DEVICES,
    ];

    private const CHUNK = 500;

    public function __construct(
        private readonly ProductDeletion $products,
        private readonly DeviceDeletion $devices,
    ) {
    }

    /**
     * @param  array<int, string>  $categories
     * @return array<string, array<string, int>>
     */
    public function counts(array $categories, Club $club): array
    {
        $counts = [];

        if (in_array(SystemResetService::CATEGORY_SALES, $categories, true)) {
            $sales = $this->sales($club);

            $counts[SystemResetService::CATEGORY_SALES] = [
                'Bestellungen' => $sales['orders']->count(),
                'Zahlungen' => $this->countIn('payments', 'order_id', $sales['orders']),
                'Tagesabschlüsse' => $sales['closings']->count(),
                'Kassenstürze' => $sales['cash_counts']->count(),
            ];

            if ($sales['kept'] > 0) {
                $counts[SystemResetService::CATEGORY_SALES]['Bleiben (gemeinsame Tage)'] = $sales['kept'];
            }
        }

        if (in_array(SystemResetService::CATEGORY_MENU, $categories, true)) {
            $counts[SystemResetService::CATEGORY_MENU] = [
                'Produkte' => Product::query()->ofClub($club)->count(),
            ];
        }

        if (in_array(SystemResetService::CATEGORY_PRODUCTS, $categories, true)) {
            $counts[SystemResetService::CATEGORY_PRODUCTS] = [
                'Produkte' => Product::query()->ofClub($club)->count(),
                'Kategorien' => ProductCategory::query()->ofClub($club)->count(),
                'Eigene Produktgruppen' => $this->ownGroups($club)->count(),
            ];
        }

        if (in_array(SystemResetService::CATEGORY_DEVICES, $categories, true)) {
            $counts[SystemResetService::CATEGORY_DEVICES] = [
                'Geräte' => $this->ownDevices($club)->where('delete_protected', false)->count(),
            ];

            if ($protected = $this->ownDevices($club)->where('delete_protected', true)->count()) {
                $counts[SystemResetService::CATEGORY_DEVICES]['Bleiben (Löschsperre)'] = $protected;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, string>  $categories
     * @return array<string, mixed>
     */
    public function exportData(array $categories, Club $club): array
    {
        $data = [];

        if (in_array(SystemResetService::CATEGORY_SALES, $categories, true)) {
            $sales = $this->sales($club);
            $orders = $sales['orders'];

            $data['orders'] = $this->rowsIn('orders', 'id', $orders);

            foreach (['order_items', 'payments', 'print_jobs', 'self_orders', 'pickup_tickets'] as $table) {
                $data[$table] = $this->rowsIn($table, 'order_id', $orders);
            }

            $data['order_item_cancellations'] = $this->rowsIn('order_item_cancellations', 'order_item_id', $data['order_items']->pluck('id'));
            $data['self_order_items'] = $this->rowsIn('self_order_items', 'self_order_id', $data['self_orders']->pluck('id'));
            $data['daily_closings'] = $this->rowsIn('daily_closings', 'id', $sales['closings']);
            $data['cash_counts'] = $this->rowsIn('cash_counts', 'id', $sales['cash_counts']);
            $data['cash_skims'] = $this->rowsIn('cash_skims', 'cash_count_id', $sales['cash_counts']);
        }

        if (array_intersect([SystemResetService::CATEGORY_MENU, SystemResetService::CATEGORY_PRODUCTS], $categories) !== []) {
            $products = Product::query()->ofClub($club)->pluck('id');
            $categoryIds = ProductCategory::query()->ofClub($club)->pluck('id');

            $data['products'] = $this->rowsIn('products', 'id', $products);
            $data['product_categories'] = $this->rowsIn('product_categories', 'id', $categoryIds);
            $data['product_groups'] = $this->rowsIn('product_groups', 'id', $data['product_categories']->pluck('product_group_id')->merge($this->ownGroups($club)->pluck('id'))->unique());
            $data['price_promotion_product'] = $this->rowsIn('price_promotion_product', 'product_id', $products);
            $data['price_promotion_category'] = $this->rowsIn('price_promotion_category', 'product_category_id', $categoryIds);
            $data['price_promotions'] = $this->rowsIn('price_promotions', 'id', $data['price_promotion_product']->merge($data['price_promotion_category'])->pluck('price_promotion_id')->unique());
        }

        if (in_array(SystemResetService::CATEGORY_DEVICES, $categories, true)) {
            // Ohne Zugangsschlüssel: die Datei geht an den Verein
            $data['devices'] = $this->ownDevices($club)->get(['id', 'name', 'status', 'delete_protected', 'created_at'])->toBase();
        }

        return [
            'exported_at' => now()->toIso8601String(),
            'club' => $club->name,
            'categories' => array_values($categories),
            'data' => $data,
        ];
    }

    /**
     * @param  array<int, string>  $categories
     */
    public function reset(array $categories, Club $club): void
    {
        if (array_diff($categories, self::CATEGORIES) !== []) {
            throw new RuntimeException('Dieser Bereich gilt für alle Vereine und kann nicht für einen einzelnen Verein zurückgesetzt werden.');
        }

        $sales = in_array(SystemResetService::CATEGORY_SALES, $categories, true);

        if ($sales && CashRegister::activeFor($club)) {
            throw new RuntimeException('Umsätze können nicht gelöscht werden, solange die RKSV-Kasse von '.$club->name.' in Betrieb ist (Aufbewahrungspflicht). Erst unter RKSV die Kasse außer Betrieb nehmen.');
        }

        DB::transaction(function () use ($categories, $club, $sales): void {
            if ($sales) {
                $this->resetSales($club);
            }

            if (in_array(SystemResetService::CATEGORY_PRODUCTS, $categories, true)) {
                $this->resetStructure($club);
            } elseif (in_array(SystemResetService::CATEGORY_MENU, $categories, true)) {
                $this->products->deleteMany(Product::query()->ofClub($club)->pluck('id'));
            }

            if (in_array(SystemResetService::CATEGORY_DEVICES, $categories, true)) {
                $this->ownDevices($club)->where('delete_protected', false)->get()
                    ->each(fn (Device $device) => $this->devices->delete($device));
            }

            // Früher gelöschte Produkte, deren Verkäufe jetzt weg sind
            $this->products->prune();
        });

        app(PriceResolver::class)->flush();
    }

    private function resetSales(Club $club): void
    {
        $sales = $this->sales($club);

        $this->deleteIn('self_orders', 'order_id', $sales['orders']);
        $this->deleteIn('orders', 'id', $sales['orders']);
        $this->deleteIn('daily_closings', 'id', $sales['closings']);
        $this->deleteIn('cash_counts', 'id', $sales['cash_counts']);
    }

    /**
     * Produkte, Kategorien und eigene Gruppen. Gemeinsame Gruppen und
     * solche mit Kategorien anderer Vereine bleiben.
     */
    private function resetStructure(Club $club): void
    {
        $categories = ProductCategory::query()->ofClub($club)->pluck('id');
        $promotions = collect();

        foreach ($categories->chunk(self::CHUNK) as $chunk) {
            $promotions = $promotions->merge(
                DB::table('price_promotion_category')->whereIn('product_category_id', $chunk->all())->pluck('price_promotion_id')
            );
        }

        $this->products->deleteMany(Product::query()->ofClub($club)->pluck('id'));
        $groups = $this->ownGroups($club)->pluck('id');

        $this->deleteIn('product_categories', 'id', $categories);
        $this->products->deleteEmptyPromotions($promotions);
        $this->deleteIn('product_groups', 'id', $groups);
    }

    /**
     * Gruppen des Vereins ohne Kategorien anderer Vereine.
     */
    private function ownGroups(Club $club): Builder
    {
        return DB::table('product_groups')
            ->where('club_id', $club->id)
            ->whereNotExists(fn (Builder $query) => $this->foreign(
                $query->from('product_categories')->whereColumn('product_categories.product_group_id', 'product_groups.id'),
                'product_categories.club_id',
                $club,
            ));
    }

    /**
     * Geräte des Vereins. Wartende gehören noch niemandem.
     */
    private function ownDevices(Club $club): EloquentBuilder
    {
        return $club->constrain(Device::query())->where('status', '!=', DeviceStatus::Pending);
    }

    /**
     * Was von den Umsätzen gelöscht wird (IDs) und wie viele
     * Bestellungen mit Artikeln des Vereins bleiben.
     *
     * @return array{orders: Collection<int, int>, closings: Collection<int, int>, cash_counts: Collection<int, int>, kept: int}
     */
    private function sales(Club $club): array
    {
        $shared = $this->sharedDays($club);

        // Nur eigene Artikel und nur selbst kassiert
        $own = fn (): Builder => DB::table('orders')
            ->whereExists(fn (Builder $query) => $query->from('order_items')->whereColumn('order_items.order_id', 'orders.id'))
            ->whereNotExists(fn (Builder $query) => $this->foreignItems($query, $club))
            ->whereNotExists(fn (Builder $query) => $this->foreignPayments($query, $club));

        // Bestellungen, die einen gemeinsamen Tag berühren, bleiben
        $orders = $own()
            ->whereNotIn(DB::raw('DATE(orders.created_at)'), $shared)
            ->whereNotExists(fn (Builder $query) => $query->from('payments')
                ->whereColumn('payments.order_id', 'orders.id')
                ->whereIn(DB::raw('DATE(payments.created_at)'), $shared))
            ->whereNotExists(fn (Builder $query) => $query->from('order_item_cancellations')
                ->join('order_items', 'order_items.id', '=', 'order_item_cancellations.order_item_id')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereIn(DB::raw('DATE(order_item_cancellations.cancelled_at)'), $shared))
            ->orderBy('orders.id')
            ->pluck('orders.id');

        $deleted = $orders->flip();
        $ownDays = $this->daysOf($own());

        // Tage, von denen danach nichts übrig ist
        $keptDays = $ownDays->reject(fn (array $row) => $deleted->has($row['order']))->pluck('day');
        $clearedDays = $ownDays->pluck('day')->unique()->diff($keptDays)->diff($shared);

        $closings = DailyClosing::query()->lazyById(50)
            ->filter(function (DailyClosing $closing) use ($club, $clearedDays, $keptDays, $shared): bool {
                $day = $closing->business_date->toDateString();

                if ($shared->contains($day) || $keptDays->contains($day)) {
                    return false;
                }

                return $clearedDays->contains($day) || $this->closingClubs($closing)->all() === [$club->id];
            })
            ->map(fn (DailyClosing $closing) => $closing->id)
            ->values()
            ->collect();

        $cashCounts = $club->constrain(DB::table('cash_counts'))
            ->whereNotIn(DB::raw('DATE(business_date)'), $shared->merge($keptDays)->unique()->values())
            ->pluck('id');

        $involved = DB::table('orders')
            ->whereExists(fn (Builder $query) => $club->constrain(
                $query->from('order_items')->whereColumn('order_items.order_id', 'orders.id'),
                'order_items.club_id',
            ))
            ->count();

        return [
            'orders' => $orders,
            'closings' => $closings,
            'cash_counts' => $cashCounts,
            'kept' => max(0, $involved - $orders->count()),
        ];
    }

    /**
     * Tage (Y-m-d), an denen auch ein anderer Verein verkauft, kassiert
     * oder storniert hat. Trainingsbestellungen zählen nicht.
     *
     * @return Collection<int, string>
     */
    private function sharedDays(Club $club): Collection
    {
        $foreignOrders = DB::table('orders')
            ->where('orders.is_training', false)
            ->where(fn (Builder $query) => $query
                ->whereExists(fn (Builder $items) => $this->foreignItems($items, $club))
                ->orWhereExists(fn (Builder $payments) => $this->foreignPayments($payments, $club)));

        $closed = DailyClosing::query()->lazyById(50)
            ->filter(fn (DailyClosing $closing) => $this->closingClubs($closing)->contains(fn (int $id) => $id !== $club->id))
            ->map(fn (DailyClosing $closing) => $closing->business_date->toDateString())
            ->values()
            ->collect();

        return $this->daysOf($foreignOrders)->pluck('day')->merge($closed)->unique()->values();
    }

    /**
     * Alle Tage, an denen diese Bestellungen boniert, bezahlt oder
     * storniert wurden.
     *
     * @return Collection<int, array{order: int, day: string}>
     */
    private function daysOf(Builder $orders): Collection
    {
        $created = (clone $orders)
            ->selectRaw('orders.id AS order_id, DATE(orders.created_at) AS day')->get();

        $paid = (clone $orders)->join('payments', 'payments.order_id', '=', 'orders.id')
            ->selectRaw('orders.id AS order_id, DATE(payments.created_at) AS day')->distinct()->get();

        $cancelled = (clone $orders)->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('order_item_cancellations', 'order_item_cancellations.order_item_id', '=', 'order_items.id')
            ->selectRaw('orders.id AS order_id, DATE(order_item_cancellations.cancelled_at) AS day')->distinct()->get();

        return $created->concat($paid)->concat($cancelled)
            ->filter(fn (object $row) => $row->day !== null)
            ->map(fn (object $row) => ['order' => (int) $row->order_id, 'day' => (string) $row->day])
            ->values();
    }

    /**
     * Im Abschluss gespeicherte Vereine (Artikel und Zahlungen).
     *
     * @return Collection<int, int>
     */
    private function closingClubs(DailyClosing $closing): Collection
    {
        $snapshot = $closing->snapshot ?? [];

        return collect(data_get($snapshot, 'clubs.clubs.*.id', []))
            ->merge(data_get($snapshot, 'orders.*.items.*.club_id', []))
            ->merge(data_get($snapshot, 'payments.*.club_id', []))
            ->merge(data_get($snapshot, 'cancellations.*.club_id', []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function foreignItems(Builder $query, Club $club): Builder
    {
        return $this->foreign(
            $query->from('order_items')->whereColumn('order_items.order_id', 'orders.id'),
            'order_items.club_id',
            $club,
        );
    }

    private function foreignPayments(Builder $query, Club $club): Builder
    {
        return $this->foreign(
            $query->from('payments')->whereColumn('payments.order_id', 'orders.id'),
            'payments.club_id',
            $club,
        );
    }

    /**
     * Gegenstück zu Club::constrain(): nur Zeilen anderer Vereine
     * (NULL = Standardverein).
     */
    private function foreign(Builder $query, string $column, Club $club): Builder
    {
        return $club->is_default
            ? $query->whereNotNull($column)->where($column, '!=', $club->id)
            : $query->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, '!=', $club->id));
    }

    private function countIn(string $table, string $column, Collection $ids): int
    {
        return (int) $ids->chunk(self::CHUNK)
            ->sum(fn (Collection $chunk) => DB::table($table)->whereIn($column, $chunk->all())->count());
    }

    private function rowsIn(string $table, string $column, Collection $ids): Collection
    {
        return $ids->chunk(self::CHUNK)
            ->flatMap(fn (Collection $chunk) => DB::table($table)->whereIn($column, $chunk->all())->get())
            ->values();
    }

    private function deleteIn(string $table, string $column, Collection $ids): void
    {
        foreach ($ids->chunk(self::CHUNK) as $chunk) {
            DB::table($table)->whereIn($column, $chunk->all())->delete();
        }
    }
}
