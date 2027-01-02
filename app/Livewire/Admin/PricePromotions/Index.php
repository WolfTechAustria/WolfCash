<?php

namespace App\Livewire\Admin\PricePromotions;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Livewire\Concerns\PicksMenuClub;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\PricePromotion;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PriceResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Preisaktionen (z. B. Happy Hour): Wochentage und Uhrzeit, fester
 * Aktionspreis oder Nachlass in Prozent, für einzelne Produkte und/oder
 * ganze Kategorien. Kasse und Self Order rechnen automatisch.
 */
class Index extends Component
{
    use ClubAdminOnly;
    use PicksMenuClub;

    public ?int $editingId = null;

    public string $name = '';

    /** @var list<string> */
    public array $weekdays = ['1', '2', '3', '4', '5', '6', '7'];

    public string $startsTime = '17:00';

    public string $endsTime = '19:00';

    public string $validFrom = '';

    public string $validUntil = '';

    public string $type = PricePromotion::TYPE_PRICE;

    public string $value = '';

    /** @var list<string> */
    public array $productIds = [];

    /** @var list<string> */
    public array $categoryIds = [];

    public bool $isActive = true;

    public function mount(): void
    {
        $this->resetForm();
    }

    protected function resetAfterMenuClubChange(): void
    {
        $this->resetForm();
    }

    private function user(): User
    {
        return auth()->user();
    }

    private function managed(int $id): PricePromotion
    {
        return PricePromotion::query()->visibleTo($this->user())->affecting($this->menuClub())->findOrFail($id);
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->weekdays = ['1', '2', '3', '4', '5', '6', '7'];
        $this->startsTime = '17:00';
        $this->endsTime = '19:00';
        $this->validFrom = '';
        $this->validUntil = '';
        $this->type = PricePromotion::TYPE_PRICE;
        $this->value = '';
        $this->productIds = [];
        $this->categoryIds = [];
        $this->isActive = true;
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        $promotion = $this->managed($id)->load(['products:id', 'categories:id']);

        $this->editingId = $promotion->id;
        $this->name = $promotion->name;
        $this->weekdays = array_map('strval', $promotion->weekdays ?? []);
        $this->startsTime = substr((string) $promotion->starts_time, 0, 5);
        $this->endsTime = substr((string) $promotion->ends_time, 0, 5);
        $this->validFrom = $promotion->valid_from?->toDateString() ?? '';
        $this->validUntil = $promotion->valid_until?->toDateString() ?? '';
        $this->type = $promotion->type;
        $this->value = number_format((float) $promotion->value, 2, '.', '');
        $this->productIds = $promotion->products->pluck('id')->map('strval')->all();
        $this->categoryIds = $promotion->categories->pluck('id')->map('strval')->all();
        $this->isActive = $promotion->is_active;
        $this->resetErrorBag();
    }

    public function save(ActivityLogger $logger, PriceResolver $resolver): void
    {
        $this->value = str_replace(',', '.', trim($this->value));

        $this->validate([
            'name' => 'required|string|max:80',
            'weekdays' => 'required|array|min:1',
            'weekdays.*' => ['integer', Rule::in(range(1, 7))],
            'startsTime' => ['required', 'date_format:H:i'],
            'endsTime' => ['required', 'date_format:H:i'],
            'validFrom' => ['nullable', 'date'],
            'validUntil' => ['nullable', 'date', 'after_or_equal:validFrom'],
            'type' => ['required', Rule::in([PricePromotion::TYPE_PRICE, PricePromotion::TYPE_PERCENT])],
            'value' => ['required', 'numeric', 'min:0', $this->type === PricePromotion::TYPE_PERCENT ? 'max:100' : 'max:9999'],
            'productIds.*' => ['integer'],
            'categoryIds.*' => ['integer'],
        ], [
            'weekdays.required' => 'Bitte mindestens einen Wochentag wählen.',
            'validUntil.after_or_equal' => '„Gültig bis“ darf nicht vor „Gültig ab“ liegen.',
            'value.required' => 'Bitte den Aktionspreis bzw. den Nachlass angeben.',
        ]);

        $products = $this->products()->pluck('id')->intersect(array_map('intval', $this->productIds))->values();
        $categories = $this->categories()->pluck('id')->intersect(array_map('intval', $this->categoryIds))->values();

        if ($products->isEmpty() && $categories->isEmpty()) {
            $this->addError('productIds', 'Bitte mindestens ein Produkt oder eine Kategorie wählen.');

            return;
        }

        $data = [
            'name' => trim($this->name),
            'is_active' => $this->isActive,
            'weekdays' => collect($this->weekdays)->map(fn ($day) => (int) $day)->unique()->sort()->values()->all(),
            'starts_time' => $this->startsTime,
            'ends_time' => $this->endsTime,
            'valid_from' => $this->validFrom !== '' ? $this->validFrom : null,
            'valid_until' => $this->validUntil !== '' ? $this->validUntil : null,
            'type' => $this->type,
            'value' => round((float) $this->value, 2),
        ];

        if (! $this->editingId) {
            $data['club_id'] = Club::normalizeId($this->menuClub());
        }

        $promotion = $this->editingId
            ? tap($this->managed($this->editingId))->update($data)
            : PricePromotion::create($data);

        /*
         * Zur Auswahl stehen nur Produkte der angezeigten Speisekarte;
         * Zuordnungen anderer Vereine bleiben beim Speichern erhalten.
         */
        $keepProducts = $promotion->products()->pluck('products.id')->diff($this->products()->pluck('id'));
        $keepCategories = $promotion->categories()->pluck('product_categories.id')->diff($this->categories()->pluck('id'));

        $promotion->products()->sync($products->merge($keepProducts)->unique()->all());
        $promotion->categories()->sync($categories->merge($keepCategories)->unique()->all());

        $resolver->flush();

        $logger->log(
            ActivityLog::PRICE_PROMOTION_CHANGED,
            ($this->editingId ? 'Preisaktion geändert: ' : 'Preisaktion angelegt: ').$promotion->name
                .' ('.$promotion->valueLabel().', '.$promotion->scheduleLabel().')',
            $promotion,
        );

        session()->flash('success', 'Preisaktion „'.$promotion->name.'“ gespeichert.');

        $this->resetForm();
    }

    public function toggleActive(int $id, PriceResolver $resolver): void
    {
        $promotion = $this->managed($id);
        $promotion->update(['is_active' => ! $promotion->is_active]);
        $resolver->flush();
    }

    public function delete(int $id, ActivityLogger $logger, PriceResolver $resolver): void
    {
        $promotion = $this->managed($id);
        $promotion->delete();
        $resolver->flush();

        $logger->log(ActivityLog::PRICE_PROMOTION_CHANGED, 'Preisaktion gelöscht: '.$promotion->name, $promotion);

        if ($this->editingId === $id) {
            $this->resetForm();
        }
    }

    /**
     * @return Collection<int, Product>
     */
    private function products(): Collection
    {
        return Product::query()
            ->ofClub($this->menuClub())
            ->where('is_deposit', false)
            ->with('category')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    private function categories(): Collection
    {
        return ProductCategory::query()
            ->ofClub($this->menuClub())
            ->with('group')
            ->orderBy('name')
            ->get();
    }

    public function status(PricePromotion $promotion, Carbon $now): string
    {
        return match (true) {
            ! $promotion->is_active => 'inactive',
            $promotion->isRunningAt($now) => 'running',
            $promotion->isExpired($now) => 'expired',
            default => 'planned',
        };
    }

    public function render()
    {
        $now = now();

        $promotions = PricePromotion::query()
            ->visibleTo($this->user())
            ->affecting($this->menuClub())
            ->with([
                'products' => fn ($query) => $query->managedBy($this->user()),
                'categories' => fn ($query) => $query->managedBy($this->user()),
            ])
            ->orderBy('name')
            ->get();

        return view('livewire.admin.price-promotions.index', [
            'promotions' => $promotions,
            'statuses' => $promotions->mapWithKeys(fn (PricePromotion $promotion) => [$promotion->id => $this->status($promotion, $now)]),
            'productOptions' => $this->products(),
            'categoryOptions' => $this->categories(),
        ])->layout('components.layouts.app');
    }
}
