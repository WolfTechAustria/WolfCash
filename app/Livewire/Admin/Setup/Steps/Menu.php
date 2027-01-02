<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Livewire\Concerns\PicksMenuClub;
use App\Models\Printer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Services\MenuEntries;
use App\Services\SetupProgress;
use App\Support\TaxRate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Erste Kategorien und Produkte; bei bestehenden Kategorien fehlende
 * Angaben (Steuersatz, Arbeitsplatz) nachtragen.
 */
class Menu extends Step
{
    use PicksMenuClub;

    private const EMPTY_ROWS = 4;

    /** Bestehende Gruppe ('' = neue anlegen). */
    public string $groupId = '';

    public string $groupName = '';

    public string $categoryName = '';

    public string $taxRate = '';

    public string $stationId = '';

    public string $printerId = '';

    /** Kategorie, in die die Produktzeilen kommen. */
    public string $productCategoryId = '';

    /** @var array<int, array{name: string, price: string}> */
    public array $rows = [];

    protected function key(): string
    {
        return SetupProgress::MENU;
    }

    public function mount(): void
    {
        // läuft sonst erst nach mount(), die Vorauswahl braucht den Verein
        $this->mountPicksMenuClub();
        $this->resetAfterMenuClubChange();
    }

    protected function resetAfterMenuClubChange(): void
    {
        $this->reset(['groupName', 'categoryName', 'taxRate', 'stationId', 'printerId']);
        $this->resetRows();

        // Gibt es nur einen, ist er fast immer gemeint (ohne Arbeitsplatz kein Bon)
        $this->stationId = $this->soleId(ProductionStation::query()->pluck('id'));
        $this->printerId = $this->soleId(Printer::query()->where('is_active', true)->pluck('id'));

        $this->groupId = (string) ($this->groups()->value('id') ?? '');
        $this->productCategoryId = (string) ($this->categories()->value('id') ?? '');
    }

    private function soleId(Collection $ids): string
    {
        return $ids->count() === 1 ? (string) $ids->first() : '';
    }

    private function resetRows(): void
    {
        $this->rows = array_fill(0, self::EMPTY_ROWS, ['name' => '', 'price' => '']);
    }

    private function groups()
    {
        return ProductGroup::query()->usableInClub($this->menuClub())->orderBy('sort_order')->orderBy('name');
    }

    private function categories()
    {
        return ProductCategory::query()->ofClub($this->menuClub())->orderBy('sort_order')->orderBy('name');
    }

    protected function persist(): void
    {
        if (trim($this->categoryName) !== '') {
            $this->addCategory();
        }

        if ($this->filledRows() !== []) {
            $this->addProducts();
        }
    }

    public function addCategory(): void
    {
        $this->validate([
            'groupId' => ['nullable', Rule::in($this->groups()->pluck('id')->all())],
            'groupName' => [Rule::requiredIf($this->groupId === ''), 'nullable', 'string', 'max:255'],
            'categoryName' => ['required', 'string', 'max:255'],
            'taxRate' => ['required', Rule::in(array_keys(TaxRate::options()))],
            'stationId' => ['nullable', Rule::exists('production_stations', 'id')],
            'printerId' => ['nullable', Rule::exists('printers', 'id')],
        ], attributes: [
            'groupId' => 'Gruppe',
            'groupName' => 'Neue Gruppe',
            'categoryName' => 'Kategorie',
            'taxRate' => 'Steuersatz',
            'stationId' => 'Arbeitsplatz',
            'printerId' => 'Drucker',
        ]);

        $category = DB::transaction(function (): ProductCategory {
            $entries = app(MenuEntries::class);

            if ($this->groupId === '') {
                $this->groupId = (string) $entries->createGroup(trim($this->groupName), $this->menuClub()?->id)->id;
            }

            return $entries->createCategory([
                'name' => trim($this->categoryName),
                'product_group_id' => (int) $this->groupId,
                'printer_id' => (int) $this->printerId ?: null,
                'production_station_id' => (int) $this->stationId ?: null,
                'club_id' => $this->menuClub()?->id,
                'tax_rate' => (float) $this->taxRate,
            ]);
        });

        // Die nächsten Produkte gehören meist in die neue Kategorie
        $this->productCategoryId = (string) $category->id;
        $this->reset(['categoryName', 'groupName']);
    }

    /**
     * @return array<int, array{name: string, price: string}>
     */
    private function filledRows(): array
    {
        return array_filter(
            $this->rows,
            fn (array $row) => trim((string) ($row['name'] ?? '')) !== '' || trim((string) ($row['price'] ?? '')) !== '',
        );
    }

    public function addRow(): void
    {
        $this->rows[] = ['name' => '', 'price' => ''];
    }

    public function addProducts(): void
    {
        $filled = $this->filledRows();

        if ($filled === []) {
            $this->addError('rows', 'Bitte zuerst mindestens ein Produkt eintragen.');

            return;
        }

        $rules = ['productCategoryId' => ['required', Rule::in($this->categories()->pluck('id')->all())]];
        $attributes = ['productCategoryId' => 'Kategorie'];

        foreach (array_keys($filled) as $index) {
            // 4,50 und 4.50 sind beide üblich
            $this->rows[$index]['price'] = str_replace(',', '.', trim((string) $this->rows[$index]['price']));

            $rules["rows.$index.name"] = ['required', 'string', 'max:255'];
            $rules["rows.$index.price"] = ['required', 'numeric', 'min:0', 'max:99999'];
            $attributes["rows.$index.name"] = 'Name';
            $attributes["rows.$index.price"] = 'Preis';
        }

        $this->validate($rules, attributes: $attributes);

        DB::transaction(function () use ($filled): void {
            foreach (array_keys($filled) as $index) {
                app(MenuEntries::class)->createProduct([
                    'name' => trim($this->rows[$index]['name']),
                    'product_category_id' => (int) $this->productCategoryId,
                    'price' => $this->rows[$index]['price'],
                    'print_mode' => Product::PRINT_GROUPED,
                    'available_quantity' => -1,
                    'is_active' => true,
                    'is_deposit' => false,
                ]);
            }
        });

        $this->resetRows();
    }

    /**
     * Fehlende Angabe einer bestehenden Kategorie nachtragen.
     */
    public function complete(int $categoryId, string $field, string $value): void
    {
        $category = ProductCategory::query()->ofClub($this->menuClub())->findOrFail($categoryId);

        if ($field === 'tax_rate' && array_key_exists($value, TaxRate::options())) {
            $category->update(['tax_rate' => (float) $value]);
        } elseif ($field === 'production_station_id' && $value !== '') {
            $category->update(['production_station_id' => ProductionStation::query()->findOrFail((int) $value)->id]);
        }
    }

    public function render(SetupProgress $progress)
    {
        return view('livewire.admin.setup.steps.menu', [
            'groups' => $this->groups()->get(),
            'categories' => $this->categories()
                ->with(['productionStation', 'printer'])
                ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
                ->get(),
            'incomplete' => $progress->incompleteCategories($this->menuClub())->orderBy('name')->get(),
            'needsStations' => $progress->needsStations(),
            'stations' => ProductionStation::query()->orderBy('name')->get(),
            'printers' => Printer::query()->orderBy('name')->get(),
            'taxRates' => TaxRate::options(),
            'isAdmin' => auth()->user()->isAdmin(),
        ]);
    }
}
