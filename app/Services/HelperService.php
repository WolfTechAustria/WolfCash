<?php

namespace App\Services;

use App\Exceptions\PaymentRejectedException;
use App\Models\Helper;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductGroup;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kontingent der Helfer: Guthaben in € oder Stück je Produktgruppe,
 * jeweils pro Geschäftstag; verbraucht wird über Helfer-Zahlungen.
 */
class HelperService
{
    /**
     * Verbrauch eines Tages.
     *
     * @return array{amount: float, groups: array<int, int>}
     */
    public function usage(Helper $helper, ?CarbonInterface $date = null): array
    {
        $date ??= today();

        // Trainingsbuchungen verbrauchen kein Kontingent
        $paymentIds = Payment::query()
            ->live()
            ->where('helper_id', $helper->id)
            ->where('payment_method', Payment::HELPER)
            ->whereDate('created_at', $date)
            ->pluck('amount', 'id');

        $groups = [];

        if ($paymentIds->isNotEmpty()) {
            $items = OrderItem::query()
                ->with('product.category')
                ->whereIn('payment_id', $paymentIds->keys())
                ->get();

            foreach ($items as $item) {
                $groupId = (int) ($item->product?->category?->product_group_id ?? 0);
                $groups[$groupId] = ($groups[$groupId] ?? 0) + $item->open_quantity;
            }
        }

        return [
            'amount' => round((float) $paymentIds->sum(), 2),
            'groups' => $groups,
        ];
    }

    /**
     * Übrig für heute: Betrag (amount), Stück je Gruppe (items) oder
     * null (unbegrenzt).
     *
     * @return array{type: string, amount: ?float, groups: list<array{id: int, name: string, allowed: int, used: int, left: int}>}
     */
    public function remaining(Helper $helper, ?CarbonInterface $date = null): array
    {
        $usage = $this->usage($helper, $date);

        $result = [
            'type' => $helper->allowance_type,
            'amount' => null,
            'groups' => [],
        ];

        if ($helper->allowance_type === Helper::ALLOWANCE_AMOUNT) {
            $result['amount'] = max(0, round((float) $helper->daily_allowance - $usage['amount'], 2));
        }

        if ($helper->allowance_type === Helper::ALLOWANCE_ITEMS) {
            $helper->loadMissing('allowances.productGroup');

            foreach ($helper->allowances as $allowance) {
                $used = $usage['groups'][$allowance->product_group_id] ?? 0;

                $result['groups'][] = [
                    'id' => $allowance->product_group_id,
                    'name' => $allowance->productGroup?->name ?? 'Gruppe #'.$allowance->product_group_id,
                    'allowed' => $allowance->quantity,
                    'used' => $used,
                    'left' => max(0, $allowance->quantity - $used),
                ];
            }
        }

        return $result;
    }

    /**
     * Kurzer Text fürs Kassen-Popup, z. B. „Noch 7,50 €“.
     */
    public function remainingLabel(Helper $helper): string
    {
        $remaining = $this->remaining($helper);

        return match ($remaining['type']) {
            Helper::ALLOWANCE_AMOUNT => 'Noch '.number_format((float) $remaining['amount'], 2, ',', '.').' € von '
                .number_format((float) $helper->daily_allowance, 2, ',', '.').' €',
            Helper::ALLOWANCE_ITEMS => collect($remaining['groups'])
                ->map(fn (array $group) => $group['name'].': noch '.$group['left'].' von '.$group['allowed'])
                ->implode(' · ') ?: 'Kein Kontingent festgelegt',
            default => 'Ohne Kontingent',
        };
    }

    /**
     * Prüft vor dem Verbuchen (in der Zahlungs-Transaktion, Helfer
     * gesperrt), ob die Positionen ins Kontingent passen.
     *
     * @param  list<array{product_id: ?int, quantity: int, total: float, is_deposit?: bool}>  $items
     */
    public function assertCanBook(Helper $helper, array $items, float $amount): void
    {
        if (! $helper->is_active) {
            throw new PaymentRejectedException("{$helper->name} ist als Helfer deaktiviert.");
        }

        if (collect($items)->contains(fn (array $item) => ! empty($item['is_deposit']))) {
            throw new PaymentRejectedException(
                'Pfand kann nicht über Helfer gebucht werden. Pfand abwählen und bar kassieren.'
            );
        }

        $remaining = $this->remaining($helper);

        if ($helper->allowance_type === Helper::ALLOWANCE_AMOUNT) {
            if ($amount - (float) $remaining['amount'] > 0.004) {
                throw new PaymentRejectedException(sprintf(
                    'Kontingent reicht nicht: %s hat heute nur noch %s € Guthaben.',
                    $helper->name,
                    number_format((float) $remaining['amount'], 2, ',', '.')
                ));
            }

            return;
        }

        if ($helper->allowance_type !== Helper::ALLOWANCE_ITEMS) {
            return;
        }

        $left = collect($remaining['groups'])->keyBy('id');
        $wanted = $this->quantitiesByGroup($items);

        foreach ($wanted as $groupId => $quantity) {
            $available = (int) ($left[$groupId]['left'] ?? 0);

            if ($quantity > $available) {
                $name = $left[$groupId]['name']
                    ?? ProductGroup::query()->whereKey($groupId)->value('name')
                    ?? 'ohne Gruppe';

                throw new PaymentRejectedException(sprintf(
                    'Kontingent reicht nicht: %s darf heute aus „%s“ nur noch %d Stück.',
                    $helper->name,
                    $name,
                    $available
                ));
            }
        }
    }

    /**
     * @param  list<array{product_id: ?int, quantity: int}>  $items
     * @return array<int, int>
     */
    private function quantitiesByGroup(array $items): array
    {
        $productIds = collect($items)->pluck('product_id')->filter()->unique();

        /** @var Collection<int, int> $groupOf */
        $groupOf = Product::withTrashed()
            ->with('category')
            ->whereKey($productIds->all())
            ->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => (int) ($product->category?->product_group_id ?? 0)]);

        $wanted = [];

        foreach ($items as $item) {
            $groupId = (int) ($groupOf[$item['product_id']] ?? 0);
            $wanted[$groupId] = ($wanted[$groupId] ?? 0) + (int) $item['quantity'];
        }

        return $wanted;
    }
}
