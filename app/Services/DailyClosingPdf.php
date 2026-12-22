<?php

namespace App\Services;

use App\Models\Club;
use App\Models\DailyClosing;
use App\Support\ClosingSnapshot;
use Illuminate\Support\Str;
use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * PDF eines Tagesabschlusses – ausschließlich aus dem gespeicherten
 * Snapshot, damit Download und E-Mail genau die abgeschlossenen
 * Werte zeigen.
 */
class DailyClosingPdf
{
    public function filename(DailyClosing $closing, ?Club $club = null): string
    {
        return 'tagesabschluss-'.$closing->business_date->format('Y-m-d')
            .($club ? '-'.Str::slug($club->short_name ?: $club->name) : '')
            .'.pdf';
    }

    /**
     * @param  Club|null  $club  nur dieser Verein (Vereins-Benutzer bzw.
     *                           Versand an den Kassier eines Vereins)
     */
    public function render(DailyClosing $closing, ?Club $club = null): string
    {
        $closing->loadMissing('closedByUser');

        $snapshot = $club
            ? ClosingSnapshot::forClub($closing->snapshot ?? [], $club)
            : ($closing->snapshot ?? []);

        return Pdf::loadView('admin.daily-closings.pdf', [
            'closing' => $closing,
            'clubFilter' => $snapshot['club_filter'] ?? null,
            'showClubs' => $club !== null || ClosingSnapshot::hasClubs($snapshot),
            'settlement' => $snapshot['clubs'] ?? [],
            'summary' => $snapshot['summary'] ?? [],
            'products' => $this->products($snapshot['orders'] ?? []),
            'payments' => $snapshot['payments'] ?? [],
            'cancellations' => $snapshot['cancellations'] ?? [],
            'helpers' => $snapshot['helpers'] ?? [],
            'discounts' => $snapshot['discounts'] ?? [],
            'cashCounts' => $snapshot['cash_counts'] ?? [],
            'tips' => $snapshot['tips'] ?? [],
            'promotions' => $snapshot['promotions'] ?? [],
            'taxes' => $snapshot['taxes'] ?? [],
            'closedBy' => $this->userName($closing),
            'businessName' => Branding::name(),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->output();
    }

    /**
     * Verkaufte (nicht stornierte) Menge und Umsatz je Produkt.
     *
     * @param  array<int, array<string, mixed>>  $orders
     * @return list<array{name: string, quantity: int, amount: float}>
     */
    public static function products(array $orders): array
    {
        $products = [];

        foreach ($orders as $order) {
            foreach ($order['items'] ?? [] as $item) {
                $quantity = max(0, (int) ($item['quantity'] ?? 0) - (int) ($item['cancelled_quantity'] ?? 0));

                if ($quantity === 0) {
                    continue;
                }

                // Pfand ist kein verkaufter Artikel (eigener Abschnitt)
                if (! empty($item['is_deposit'])) {
                    continue;
                }

                $name = (string) ($item['product_name'] ?? 'Unbekanntes Produkt');
                $products[$name] ??= ['name' => $name, 'quantity' => 0, 'amount' => 0.0];
                $products[$name]['quantity'] += $quantity;
                $products[$name]['amount'] += $quantity * (float) ($item['price'] ?? 0);
            }
        }

        uasort($products, fn ($a, $b) => [$b['amount'], $a['name']] <=> [$a['amount'], $b['name']]);

        return array_values($products);
    }

    private function userName(DailyClosing $closing): string
    {
        $user = $closing->closedByUser;

        if (! $user) {
            return 'Nicht zugeordnet';
        }

        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : ($user->name ?? 'Benutzer #'.$user->id);
    }
}
