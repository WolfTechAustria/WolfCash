<?php

namespace App\Services;

use App\Models\DailyClosing;
use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * PDF eines Tagesabschlusses – ausschließlich aus dem gespeicherten
 * Snapshot, damit Download und E-Mail genau die abgeschlossenen
 * Werte zeigen.
 */
class DailyClosingPdf
{
    public function filename(DailyClosing $closing): string
    {
        return 'tagesabschluss-'.$closing->business_date->format('Y-m-d').'.pdf';
    }

    public function render(DailyClosing $closing): string
    {
        $closing->loadMissing('closedByUser');

        $snapshot = $closing->snapshot ?? [];

        return Pdf::loadView('admin.daily-closings.pdf', [
            'closing' => $closing,
            'summary' => $snapshot['summary'] ?? [],
            'products' => $this->products($snapshot['orders'] ?? []),
            'payments' => $snapshot['payments'] ?? [],
            'cancellations' => $snapshot['cancellations'] ?? [],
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
    private function products(array $orders): array
    {
        $products = [];

        foreach ($orders as $order) {
            foreach ($order['items'] ?? [] as $item) {
                $quantity = max(0, (int) ($item['quantity'] ?? 0) - (int) ($item['cancelled_quantity'] ?? 0));

                if ($quantity === 0) {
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
