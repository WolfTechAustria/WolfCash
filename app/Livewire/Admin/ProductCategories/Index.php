<?php

namespace App\Livewire\Admin\ProductCategories;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Livewire\Concerns\PicksMenuClub;
use Illuminate\Validation\Rule;
use App\Models\Club;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use Livewire\Component;
use App\Models\Printer;
use App\Models\ProductionStation;

class Index extends Component
{
    use ClubAdminOnly;
    use PicksMenuClub;

    public string $name = '';

    public ?int $product_group_id = null;
    public ?int $printer_id = null;
    public ?int $production_station_id = null;

    /** Verein, dem der Umsatz gehört (leer = Standardverein). */
    public ?int $club_id = null;

    /** Umsatzsteuersatz (Pflicht; Produkte können abweichen). */
    public ?string $tax_rate = null;

    public ?int $editingId = null;

    public ?int $filterGroupId = null;

    protected function rules(): array
    {
        return [
            'name' => 'required|max:255',

            'product_group_id' => [
                'required',
                Rule::in(ProductGroup::query()->usableInClub($this->menuClub())->pluck('id')->all()),
            ],

            'printer_id'
            => 'nullable|exists:printers,id',

            'production_station_id'
            => 'nullable|exists:production_stations,id',

            'club_id'
            => 'nullable|exists:clubs,id',

            'tax_rate' => ['required', Rule::in(array_keys(\App\Support\TaxRate::options()))],
        ];
    }

    protected function messages(): array
    {
        return [
            'tax_rate.required' => 'Bitte einen Steuersatz wählen.',
            'tax_rate.in' => 'Bitte einen gültigen Steuersatz wählen.',
        ];
    }

    protected function resetAfterMenuClubChange(): void
    {
        $this->resetForm();
        $this->filterGroupId = null;
    }

    /**
     * Kategorie der angezeigten Speisekarte (Vereins-Admins: nur
     * eigene; fremde ergeben 404).
     */
    private function managed(int $id): ProductCategory
    {
        return ProductCategory::query()->ofClub($this->menuClub())->findOrFail($id);
    }

    public function save(): void
    {
        $this->validate();

        // Vereins-Admins und gewählte Speisekarte: immer dieser Verein.
        $club = $this->menuClub() ?? $this->club_id;

        $data = [
            'name' => $this->name,
            'product_group_id' => $this->product_group_id,
            'printer_id' => $this->printer_id,
            'production_station_id' => $this->production_station_id,
            'club_id' => Club::normalizeId($club),
            'tax_rate' => (float) $this->tax_rate,
        ];

        if ($this->editingId) {
            $this->managed($this->editingId)->update($data);
        } else {
            $data['sort_order'] = (int) ProductCategory::where('product_group_id', $this->product_group_id)
                ->max('sort_order') + 1;

            ProductCategory::create($data);
        }

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset([
            'name',
            'product_group_id',
            'printer_id',
            'production_station_id',
            'club_id',
            'tax_rate',
            'editingId',
        ]);
    }

    public function edit(int $id): void
    {
        $category = $this->managed($id);

        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->product_group_id = $category->product_group_id;
        $this->printer_id = $category->printer_id;
        $this->production_station_id = $category->production_station_id;
        $this->club_id = $category->club_id;
        $this->tax_rate = $category->tax_rate !== null ? \App\Support\TaxRate::key($category->tax_rate) : null;
    }

    /**
     * @param array<int, int|string> $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $allowed = ProductCategory::query()->ofClub($this->menuClub())->whereKey($orderedIds)->pluck('id')->all();

        foreach ($orderedIds as $index => $id) {
            if (in_array((int) $id, $allowed, true)) {
                ProductCategory::whereKey($id)->update(['sort_order' => $index]);
            }
        }
    }

    public function delete(int $id): void
    {
        $category = $this->managed($id)->loadCount('products');

        if ($category->products_count > 0) {
            $this->addError('delete', 'Diese Kategorie kann nicht gelöscht werden, solange Produkte zugeordnet sind.');
            return;
        }

        $category->delete();
    }

    public function render()
    {
        return view(
            'livewire.admin.product-categories.index',
            [
                'categories' => ProductCategory::with(['group', 'club'])
                    ->ofClub($this->menuClub())
                    ->when(
                        $this->filterGroupId,
                        fn ($query) => $query->where('product_group_id', $this->filterGroupId)
                    )
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(),

                'groups' => ProductGroup::query()
                    ->usableInClub($this->menuClub())
                    ->orderBy('name')
                    ->get(),

                'printers' => Printer::orderBy('name')
                    ->get(),

                'stations' => ProductionStation::orderBy('name')
                    ->get(),

                // Auswahl und Spalte nur, wenn alle Vereine gemischt sind
                'clubs' => $this->showsAllMenus() ? Club::ordered() : collect(),
                'taxRates' => \App\Support\TaxRate::options(),
            ]
        )->layout('components.layouts.app');
    }
}
