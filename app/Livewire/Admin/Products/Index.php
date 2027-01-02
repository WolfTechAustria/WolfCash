<?php

namespace App\Livewire\Admin\Products;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Livewire\Concerns\PicksMenuClub;
use Illuminate\Validation\Rule;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\ActivityLogger;

class Index extends Component
{
    use ClubAdminOnly;
    use PicksMenuClub;

    public string $name = '';

    public ?int $product_category_id = null;

    public string $price = '';

    public string $print_mode = 'grouped';

    public int $available_quantity = -1;

    public bool $is_active = true;

    /*
     * Pfandartikel (z. B. Becherpfand) bzw. Pfand, das mit diesem
     * Artikel automatisch mitgebucht wird.
     */
    public bool $is_deposit = false;

    public ?int $deposit_product_id = null;

    /** Eigener Steuersatz; leer = wie Kategorie. */
    public string $tax_rate = '';

    public ?int $editingId = null;

    public string $search = '';

    public ?int $filterCategoryId = null;

    protected function rules(): array
    {
        return [
            'name' => 'required',

            'product_category_id' => [
                'required',
                Rule::in(ProductCategory::query()->ofClub($this->menuClub())->pluck('id')->all()),
            ],

            'price' => 'required|numeric|min:0',

            'print_mode' => 'required',

            'available_quantity' => 'required|integer|min:-1',

            'tax_rate' => ['nullable', Rule::in(array_keys(\App\Support\TaxRate::options()))],

            'deposit_product_id' => [
                'nullable',
                Rule::in($this->depositProducts()->pluck('id')->all()),
            ],
        ];
    }

    protected function resetAfterMenuClubChange(): void
    {
        $this->resetForm();
        $this->filterCategoryId = null;
    }

    /**
     * Produkt der angezeigten Speisekarte (Vereins-Admins: immer nur
     * Produkte aus Kategorien des eigenen Vereins).
     */
    private function managed(int $id): Product
    {
        return Product::query()->ofClub($this->menuClub())->findOrFail($id);
    }

    /**
     * Pfandartikel zur Auswahl: eigene, dazu der beim bearbeiteten
     * Produkt schon hinterlegte (kann vom Gesamt-Admin stammen).
     */
    private function depositProducts(): Collection
    {
        $current = $this->editingId ? $this->managed($this->editingId)->deposit_product_id : null;

        return Product::query()
            ->where('is_deposit', true)
            ->whereKeyNot($this->editingId ?? 0)
            ->when($this->menuClub(), fn ($query, $club) => $query->where(
                fn ($own) => $own->ofClub($club)->orWhere('id', $current)
            ))
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        $validated = $this->validate();

        $data = [
            'name' => $this->name,
            'product_category_id' => $this->product_category_id,
            'price' => $this->price,
            'print_mode' => $this->print_mode,
            'available_quantity' => $this->available_quantity,
            'is_active' => $this->is_active,
            'is_deposit' => $this->is_deposit,
            'tax_rate' => $this->tax_rate !== '' ? (float) $this->tax_rate : null,
            // Pfandartikel: kein Bon, kein Bestand, selbst ohne Pfand
            'deposit_product_id' => $this->is_deposit ? null : $this->deposit_product_id,
        ];

        if ($this->is_deposit) {
            $data['print_mode'] = Product::PRINT_NONE;
            $data['available_quantity'] = -1;
        }

        if ($this->editingId) {
            $product = $this->managed($this->editingId);
            $product->update($data);

            $this->logChanges($product);
        } else {
            $data['sort_order'] = (int) Product::where('product_category_id', $this->product_category_id)
                ->max('sort_order') + 1;

            $product = Product::create($data);

            app(ActivityLogger::class)->log(
                ActivityLog::PRODUCT_CREATED,
                sprintf(
                    'Produkt „%s“ angelegt (%s €)',
                    $product->name,
                    number_format((float) $product->price, 2, ',', '.')
                ),
                $product,
                ['attributes' => $data],
            );
        }

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset([
            'name',
            'product_category_id',
            'price',
            'editingId',
            'is_deposit',
            'deposit_product_id',
            'tax_rate',
        ]);

        $this->print_mode = 'grouped';
        $this->available_quantity = -1;
        $this->is_active = true;
    }

    /**
     * @param array<int, int|string> $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $allowed = Product::query()->ofClub($this->menuClub())->whereKey($orderedIds)->pluck('id')->all();

        foreach ($orderedIds as $index => $id) {
            if (in_array((int) $id, $allowed, true)) {
                Product::whereKey($id)->update(['sort_order' => $index]);
            }
        }
    }

    public function delete(int $id)
    {
        $product = $this->managed($id);
        $product->delete();

        app(ActivityLogger::class)->log(
            ActivityLog::PRODUCT_DELETED,
            "Produkt „{$product->name}“ gelöscht",
            $product,
            ['price' => (float) $product->price],
        );
    }

    public function toggleActive(int $id): void
    {
        $product = $this->managed($id);

        $product->update([
            'is_active' => ! $product->is_active,
        ]);

        $this->logChanges($product);
    }

    /**
     * Nur tatsächlich geänderte Felder mit altem und neuem Wert,
     * damit z. B. Preisänderungen nachvollziehbar bleiben.
     */
    private function logChanges(Product $product): void
    {
        $changes = collect($product->getChanges())
            ->except(['updated_at'])
            ->map(fn (mixed $value, string $key) => [
                'old' => $product->getPrevious()[$key] ?? null,
                'new' => $value,
            ]);

        if ($changes->isEmpty()) {
            return;
        }

        app(ActivityLogger::class)->log(
            ActivityLog::PRODUCT_UPDATED,
            "Produkt „{$product->name}“ geändert: ".$changes->keys()->implode(', '),
            $product,
            ['changes' => $changes->all()],
        );
    }

    public function edit(int $id): void
    {
        $product = $this->managed($id);

        $this->editingId = $product->id;

        $this->name = $product->name;

        $this->product_category_id = $product->product_category_id;

        $this->price = $product->price;

        $this->print_mode = $product->print_mode;

        $this->available_quantity = $product->available_quantity;

        $this->is_active = $product->is_active;

        $this->is_deposit = (bool) $product->is_deposit;

        $this->deposit_product_id = $product->deposit_product_id;

        $this->tax_rate = $product->tax_rate !== null ? \App\Support\TaxRate::key($product->tax_rate) : '';
    }



    public function render()
    {
        return view('livewire.admin.products.index', [
            'categories' => ProductCategory::with('group')
                ->ofClub($this->menuClub())
                ->orderBy('name')
                ->get(),

            'taxRates' => \App\Support\TaxRate::options(),

            'depositProducts' => $this->depositProducts(),

            'products' => Product::query()->ofClub($this->menuClub())->with([
                'depositProduct',
                'category.group',
                'category.printer',
                'category.productionStation',
            ])
                ->when(
                    $this->search,
                    fn ($query) =>
                    $query->where(
                        'name',
                        'like',
                        '%' . $this->search . '%'
                    )
                )
                ->when(
                    $this->filterCategoryId,
                    fn ($query) =>
                    $query->where('product_category_id', $this->filterCategoryId)
                )
                ->orderBy('sort_order')
                 ->orderBy('name')
                ->get(),


        ])->layout('components.layouts.app');
    }
}
