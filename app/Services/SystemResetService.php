<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Löscht Veranstaltungsdaten kategorienweise, damit WolfCash für eine
 * neue Veranstaltung (ggf. eines anderen Vereins) oder beim Verleihen
 * des Systems ohne manuellen DB-Zugriff zurückgesetzt werden kann.
 *
 * Wegen der Fremdschlüssel-Kaskaden im Schema erzwingen "tables",
 * "products" und "printing" technisch immer auch "sales" (siehe
 * resolveCategories()) — sonst blieben verwaiste/inkonsistente
 * Bestelldaten zurück oder die Löschung würde an einem restrict-FK
 * scheitern (self_orders.table_id, print_outputs.printer_id).
 */
class SystemResetService
{
    public const CATEGORY_SALES = 'sales';

    public const CATEGORY_TABLES = 'tables';

    /** Nur die Produkte; Kategorien, Gruppen und Umsätze bleiben. */
    public const CATEGORY_MENU = 'menu';

    public const CATEGORY_PRODUCTS = 'products';

    public const CATEGORY_PRINTING = 'printing';

    public const CATEGORY_DEVICES = 'devices';

    public const CATEGORY_SETTINGS = 'settings';

    public const CATEGORY_ACTIVITY_LOG = 'activity_log';

    /**
     * Kategorien, deren Auswahl zwingend auch "sales" mit einbezieht.
     */
    private const REQUIRES_SALES = [
        self::CATEGORY_TABLES,
        self::CATEGORY_PRODUCTS,
        self::CATEGORY_PRINTING,
    ];

    /**
     * Tabellen je Kategorie, deren ID-Zähler nach dem Reset neu
     * gesetzt werden — inkl. der per FK-Kaskade mitgelöschten
     * Kindtabellen, damit z. B. Bestellungen wieder bei #1 beginnen.
     */
    private const SEQUENCE_TABLES = [
        self::CATEGORY_SALES => [
            'orders',
            'order_items',
            'order_item_cancellations',
            'payments',
            'card_payments',
            'print_jobs',
            'print_outputs',
            'self_orders',
            'self_order_items',
            'table_order_sessions',
            'daily_closings',
            'cash_counts',
            'cash_skims',
            'events',
            'pickup_tickets',
        ],
        self::CATEGORY_TABLES => ['tables'],
        self::CATEGORY_MENU => ['products', 'product_reservations', 'price_promotions'],
        self::CATEGORY_PRODUCTS => [
            'products',
            'product_categories',
            'product_groups',
            'product_reservations',
            'price_promotions',
        ],
        self::CATEGORY_PRINTING => ['printers', 'production_stations'],
        self::CATEGORY_DEVICES => ['devices', 'mobile_session_codes'],
        self::CATEGORY_SETTINGS => ['settings'],
        self::CATEGORY_ACTIVITY_LOG => ['activity_logs'],
    ];

    /**
     * @param array<int, string> $selected
     * @return array<int, string>
     */
    public function resolveCategories(array $selected): array
    {
        $categories = $selected;

        foreach (self::REQUIRES_SALES as $category) {
            if (
                in_array($category, $selected, true)
                && ! in_array(self::CATEGORY_SALES, $categories, true)
            ) {
                $categories[] = self::CATEGORY_SALES;
            }
        }

        return array_values(array_unique($categories));
    }

    /**
     * @param array<int, string> $categories
     * @return array<string, array<string, int>>
     */
    public function counts(array $categories): array
    {
        $categories = $this->resolveCategories($categories);

        $counts = [];

        if (in_array(self::CATEGORY_SALES, $categories, true)) {
            $counts[self::CATEGORY_SALES] = [
                'Bestellungen' => DB::table('orders')->count(),
                'Zahlungen' => DB::table('payments')->count(),
                'Self-Order-Bestellungen' => DB::table('self_orders')->count(),
                'Tagesabschlüsse' => DB::table('daily_closings')->count(),
                'Veranstaltungen' => DB::table('events')->count(),
            ];
        }

        if (in_array(self::CATEGORY_TABLES, $categories, true)) {
            $counts[self::CATEGORY_TABLES] = [
                'Tische' => DB::table('tables')->count(),
            ];
        }

        if (in_array(self::CATEGORY_MENU, $categories, true)) {
            $counts[self::CATEGORY_MENU] = [
                'Produkte' => DB::table('products')->whereNull('deleted_at')->count(),
            ];
        }

        if (in_array(self::CATEGORY_PRODUCTS, $categories, true)) {
            $counts[self::CATEGORY_PRODUCTS] = [
                'Produkte' => DB::table('products')->whereNull('deleted_at')->count(),
                'Kategorien' => DB::table('product_categories')->count(),
                'Produktgruppen' => DB::table('product_groups')->count(),
                'Preisaktionen' => DB::table('price_promotions')->count(),
            ];
        }

        if (in_array(self::CATEGORY_PRINTING, $categories, true)) {
            $counts[self::CATEGORY_PRINTING] = [
                'Drucker' => DB::table('printers')->count(),
                'Arbeitsplätze' => DB::table('production_stations')->count(),
            ];
        }

        if (in_array(self::CATEGORY_DEVICES, $categories, true)) {
            $counts[self::CATEGORY_DEVICES] = [
                'Geräte' => DB::table('devices')->whereNull('deleted_at')->where('delete_protected', false)->count(),
            ];

            // Stammgeräte mit Löschsperre bleiben erhalten
            if ($protected = DB::table('devices')->where('delete_protected', true)->count()) {
                $counts[self::CATEGORY_DEVICES]['Bleiben (Löschsperre)'] = $protected;
            }
        }

        if (in_array(self::CATEGORY_SETTINGS, $categories, true)) {
            $counts[self::CATEGORY_SETTINGS] = [
                'Gespeicherte Einstellungen' => DB::table('settings')->count(),
            ];
        }

        if (in_array(self::CATEGORY_ACTIVITY_LOG, $categories, true)) {
            $counts[self::CATEGORY_ACTIVITY_LOG] = [
                'Protokolleinträge' => DB::table('activity_logs')->count(),
            ];
        }

        return $counts;
    }

    /**
     * @param array<int, string> $categories
     * @return array<string, mixed>
     */
    public function exportData(array $categories): array
    {
        $categories = $this->resolveCategories($categories);

        $data = [];

        if (in_array(self::CATEGORY_SALES, $categories, true)) {
            $data['orders'] = DB::table('orders')->get();
            $data['order_items'] = DB::table('order_items')->get();
            $data['order_item_cancellations'] = DB::table('order_item_cancellations')->get();
            $data['payments'] = DB::table('payments')->get();
            $data['print_jobs'] = DB::table('print_jobs')->get();
            $data['print_outputs'] = DB::table('print_outputs')->get();
            $data['self_orders'] = DB::table('self_orders')->get();
            $data['self_order_items'] = DB::table('self_order_items')->get();
            $data['table_order_sessions'] = DB::table('table_order_sessions')->get();
            $data['daily_closings'] = DB::table('daily_closings')->get();
            $data['cash_counts'] = DB::table('cash_counts')->get();
            $data['cash_skims'] = DB::table('cash_skims')->get();
            $data['events'] = DB::table('events')->get();
            $data['pickup_tickets'] = DB::table('pickup_tickets')->get();
        }

        if (in_array(self::CATEGORY_TABLES, $categories, true)) {
            $data['tables'] = DB::table('tables')->get();
        }

        if (array_intersect([self::CATEGORY_MENU, self::CATEGORY_PRODUCTS], $categories) !== []) {
            $data['products'] = DB::table('products')->get();
            $data['product_categories'] = DB::table('product_categories')->get();
            $data['product_groups'] = DB::table('product_groups')->get();
            $data['price_promotions'] = DB::table('price_promotions')->get();
            $data['price_promotion_product'] = DB::table('price_promotion_product')->get();
            $data['price_promotion_category'] = DB::table('price_promotion_category')->get();
        }

        if (in_array(self::CATEGORY_PRINTING, $categories, true)) {
            $data['printers'] = DB::table('printers')->get();
            $data['production_stations'] = DB::table('production_stations')->get();
        }

        if (in_array(self::CATEGORY_DEVICES, $categories, true)) {
            $data['devices'] = DB::table('devices')->get();
        }

        if (in_array(self::CATEGORY_SETTINGS, $categories, true)) {
            $data['settings'] = DB::table('settings')->get();
        }

        if (in_array(self::CATEGORY_ACTIVITY_LOG, $categories, true)) {
            $data['activity_logs'] = DB::table('activity_logs')->get();
        }

        return [
            'exported_at' => now()->toIso8601String(),
            'categories' => $categories,
            'data' => $data,
        ];
    }

    /**
     * @param array<int, string> $categories
     */
    public function reset(array $categories): void
    {
        /*
         * Abhängigkeiten werden hier nochmal aufgelöst, statt uns
         * darauf zu verlassen, dass der Aufrufer das schon gemacht
         * hat — sonst könnte ein Aufruf mit nur "tables" an der
         * self_orders.table_id-Restriktion scheitern.
         */
        $categories = $this->resolveCategories($categories);

        /*
         * RKSV: Solange eine Registrierkasse in Betrieb ist, gehören die
         * Umsätze zu den Grundaufzeichnungen (7 Jahre aufbewahren).
         * Das DEP selbst wird nie gelöscht.
         */
        if (in_array(self::CATEGORY_SALES, $categories, true) && \App\Models\CashRegister::anyActive()) {
            throw new \RuntimeException('Umsätze können nicht gelöscht werden, solange eine RKSV-Kasse in Betrieb ist (Aufbewahrungspflicht). Erst unter RKSV die Kasse außer Betrieb nehmen.');
        }

        DB::transaction(function () use ($categories): void {
            /*
             * Reihenfolge ist wichtig: self_orders muss vor
             * table_order_sessions/tables weg (restrictOnDelete),
             * printing muss nach sales laufen (print_outputs.printer_id
             * ist restrictOnDelete).
             */
            if (in_array(self::CATEGORY_SALES, $categories, true)) {
                DB::table('self_orders')->delete();

                /*
                 * Aktive QR-Codes gehören zum Tisch, nicht zum Umsatz:
                 * gedruckte Tischkarten bleiben gültig. Nur bereits
                 * ersetzte (inaktive) Codes werden aufgeräumt. Mit den
                 * Tischen selbst fallen auch die aktiven per Kaskade weg.
                 */
                DB::table('table_order_sessions')->where('active', false)->delete();
                DB::table('pickup_tickets')->delete();
                DB::table('orders')->delete();
                DB::table('daily_closings')->delete();
                DB::table('cash_counts')->delete();
                DB::table('events')->delete();
                DB::table('staff_messages')->delete();

                // Gelöschte Geräte waren nur noch für diese Umsätze gespeichert
                DB::table('devices')
                    ->whereNotNull('deleted_at')
                    ->whereNotExists(fn ($query) => $query->from('payments')->whereColumn('payments.device_id', 'devices.id'))
                    ->delete();
            }

            if (in_array(self::CATEGORY_PRODUCTS, $categories, true)) {
                DB::table('price_promotions')->delete();
                DB::table('products')->delete();
                DB::table('product_categories')->delete();
                DB::table('product_groups')->delete();
            } elseif (in_array(self::CATEGORY_MENU, $categories, true)) {
                app(ProductDeletion::class)->deleteMany(Product::query()->pluck('id'));
            }

            // Gelöschte Produkte waren nur noch für Umsätze gespeichert
            app(ProductDeletion::class)->prune();

            if (in_array(self::CATEGORY_TABLES, $categories, true)) {
                DB::table('tables')->delete();
            }

            if (in_array(self::CATEGORY_PRINTING, $categories, true)) {
                DB::table('printers')->delete();
                DB::table('production_stations')->delete();

                $printerKeys = [Setting::RECEIPT_PRINTER_ID, Setting::STATIONARY_PRINTER_ID];

                DB::table('settings')->whereIn('key', $printerKeys)->delete();

                foreach ($printerKeys as $key) {
                    Cache::forget('setting:'.$key);
                }
            }

            if (in_array(self::CATEGORY_DEVICES, $categories, true)) {
                try {
                    DB::table('devices')->where('delete_protected', false)->delete();
                } catch (Throwable $exception) {
                    throw new RuntimeException(
                        'Geräte konnten nicht gelöscht werden, da noch Zahlungen '
                        .'einem Gerät zugeordnet sind. Bitte zusätzlich "Umsätze '
                        .'& Bestellungen" zurücksetzen.',
                        previous: $exception
                    );
                }
            }

            if (in_array(self::CATEGORY_SETTINGS, $categories, true)) {
                // Auch Schlüssel außerhalb von Setting::keys() (Updates, E-Mail)
                // aus dem Cache nehmen, sonst gelten sie bis zu einer Stunde weiter.
                $storedKeys = DB::table('settings')->pluck('key')->all();

                DB::table('settings')->delete();

                // Hochgeladenes Logo der Startseite gehört zu den Einstellungen
                \App\Support\StartLogo::deleteFiles();

                foreach (array_unique([...Setting::keys(), ...$storedKeys]) as $key) {
                    Cache::forget('setting:'.$key);
                }
            }

            /*
             * Direkt über den Query Builder, da das Model Löschungen
             * einzelner Einträge verbietet. Der Reset selbst wird danach
             * vom Aufrufer als erster neuer Eintrag protokolliert.
             */
            if (in_array(self::CATEGORY_ACTIVITY_LOG, $categories, true)) {
                DB::table('activity_logs')->delete();
            }
        });

        /*
         * Preisaktionen können weggefallen sein.
         */
        app(PriceResolver::class)->flush();

        /*
         * Erst nach dem Commit: Sequence-Änderungen sind in PostgreSQL
         * nicht transaktional und würden bei einem Rollback nicht
         * zurückgenommen. Gesetzt wird auf MAX(id) + 1 statt stur auf 1,
         * damit ein Zähler nie unter noch vorhandene Datensätze fällt.
         */
        foreach ($categories as $category) {
            foreach (self::SEQUENCE_TABLES[$category] ?? [] as $table) {
                $this->resetSequence($table);
            }
        }
    }

    private function resetSequence(string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $maxId = (int) DB::table($table)->max('id');

        match (DB::getDriverName()) {
            'pgsql' => DB::statement(
                "SELECT setval(pg_get_serial_sequence(?, 'id'), ?, false)",
                [$table, $maxId + 1]
            ),
            'mysql', 'mariadb' => DB::statement(
                'ALTER TABLE `'.$table.'` AUTO_INCREMENT = '.($maxId + 1)
            ),
            'sqlite' => $this->resetSqliteSequence($table, $maxId),
            default => null,
        };
    }

    private function resetSqliteSequence(string $table, int $maxId): void
    {
        $hasSequenceTable = DB::table('sqlite_master')
            ->where('type', 'table')
            ->where('name', 'sqlite_sequence')
            ->exists();

        if (! $hasSequenceTable) {
            return;
        }

        if ($maxId === 0) {
            DB::table('sqlite_sequence')->where('name', $table)->delete();

            return;
        }

        DB::table('sqlite_sequence')
            ->where('name', $table)
            ->update(['seq' => $maxId]);
    }
}
