<?php

namespace App\Livewire\Admin\Helpers;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Helper;
use App\Models\ProductGroup;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\HelperService;
use Barryvdh\DomPDF\Facade\Pdf;
use F9WebLtd\QrCode\Facades\QrCode;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Helferliste mit Verpflegungs-Kontingent und Helferkarten (QR).
 * Statt einer eigenen Karte kann der QR-Code eines vorhandenen
 * Ausweises (z. B. Backstage-Karte) als Code übernommen werden.
 */
class Index extends Component
{
    use ClubAdminOnly;

    public ?int $editingId = null;

    public string $name = '';

    public ?string $clubId = null;

    public string $code = '';

    public string $allowanceType = Helper::ALLOWANCE_AMOUNT;

    public string $dailyAllowance = '';

    /** @var array<int|string, string> Produktgruppe => Stück */
    public array $groupAllowances = [];

    public string $note = '';

    public bool $isActive = true;

    public string $search = '';

    public function mount(): void
    {
        $this->resetForm();
    }

    private function user(): User
    {
        return auth()->user();
    }

    private function managed(int $id): Helper
    {
        return Helper::query()->visibleTo($this->user())->findOrFail($id);
    }

    /**
     * Neues Formular: Kontingent vom zuletzt angelegten Helfer übernehmen,
     * damit viele Helfer schnell gleich angelegt werden können.
     */
    public function resetForm(): void
    {
        $last = Helper::query()->visibleTo($this->user())->with('allowances')->latest('id')->first();

        $this->editingId = null;
        $this->name = '';
        $this->code = '';
        $this->note = '';
        $this->isActive = true;
        $this->clubId = $this->user()->restrictedClub() ? (string) $this->user()->restrictedClub()->id : (string) Club::defaultId();
        $this->allowanceType = $last?->allowance_type ?? Helper::ALLOWANCE_AMOUNT;
        $this->dailyAllowance = $last?->daily_allowance !== null ? number_format((float) $last->daily_allowance, 2, '.', '') : '';
        $this->groupAllowances = $last
            ? $last->allowances->mapWithKeys(fn ($a) => [$a->product_group_id => (string) $a->quantity])->all()
            : [];
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        $helper = $this->managed($id)->load('allowances');

        $this->editingId = $helper->id;
        $this->name = $helper->name;
        $this->code = $helper->code;
        $this->note = (string) $helper->note;
        $this->isActive = $helper->is_active;
        $this->clubId = (string) Club::resolveId($helper->club_id);
        $this->allowanceType = $helper->allowance_type;
        $this->dailyAllowance = $helper->daily_allowance !== null ? number_format((float) $helper->daily_allowance, 2, '.', '') : '';
        $this->groupAllowances = $helper->allowances->mapWithKeys(fn ($a) => [$a->product_group_id => (string) $a->quantity])->all();
        $this->resetErrorBag();
    }

    /**
     * Gescannter Code (Backstage-Karte o. ä.) für diesen Helfer.
     */
    public function useScannedCode(string $code): void
    {
        $this->code = Helper::normalizeCode($code);
    }

    public function save(ActivityLogger $logger): void
    {
        $this->code = Helper::normalizeCode($this->code);
        $this->dailyAllowance = str_replace(',', '.', trim($this->dailyAllowance));

        $clubIds = $this->user()->restrictedClub()
            ? [$this->user()->restrictedClub()->id]
            : Club::ordered()->pluck('id')->all();

        $this->validate([
            'name' => 'required|string|max:120',
            'clubId' => ['required', Rule::in(array_map('strval', $clubIds))],
            'code' => ['nullable', 'string', 'max:190', Rule::unique('helpers', 'code')->ignore($this->editingId)],
            'allowanceType' => ['required', Rule::in(array_keys(Helper::allowanceLabels()))],
            'dailyAllowance' => [Rule::requiredIf($this->allowanceType === Helper::ALLOWANCE_AMOUNT), 'nullable', 'numeric', 'min:0', 'max:9999'],
            'groupAllowances.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'note' => 'nullable|string|max:255',
        ], [
            'code.unique' => 'Dieser Code gehört schon einem anderen Helfer.',
            'dailyAllowance.required' => 'Bitte das Guthaben pro Tag angeben.',
        ]);

        $groups = collect($this->groupAllowances)
            ->map(fn ($quantity) => (int) $quantity)
            ->filter(fn (int $quantity) => $quantity > 0)
            ->only($this->groups()->pluck('id')->all());

        if ($this->allowanceType === Helper::ALLOWANCE_ITEMS && $groups->isEmpty()) {
            $this->addError('groupAllowances', 'Bitte für mindestens eine Produktgruppe eine Stückzahl angeben.');

            return;
        }

        $data = [
            'name' => trim($this->name),
            'club_id' => Club::normalizeId($this->clubId),
            'code' => $this->code !== '' ? $this->code : ($this->editingId ? $this->managed($this->editingId)->code : Helper::generateCode()),
            'allowance_type' => $this->allowanceType,
            'daily_allowance' => $this->allowanceType === Helper::ALLOWANCE_AMOUNT ? round((float) $this->dailyAllowance, 2) : null,
            'is_active' => $this->isActive,
            'note' => trim($this->note) ?: null,
        ];

        $helper = $this->editingId
            ? tap($this->managed($this->editingId))->update($data)
            : Helper::create($data);

        $helper->allowances()->delete();

        if ($this->allowanceType === Helper::ALLOWANCE_ITEMS) {
            foreach ($groups as $groupId => $quantity) {
                $helper->allowances()->create(['product_group_id' => $groupId, 'quantity' => $quantity]);
            }
        }

        $logger->log(
            ActivityLog::HELPER_CHANGED,
            ($this->editingId ? 'Helfer geändert: ' : 'Helfer angelegt: ').$helper->name,
            $helper,
            ['allowance_type' => $helper->allowance_type],
        );

        session()->flash('success', 'Helfer „'.$helper->name.'“ gespeichert.');

        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $helper = $this->managed($id);
        $helper->update(['is_active' => ! $helper->is_active]);
    }

    public function delete(int $id, ActivityLogger $logger): void
    {
        $helper = $this->managed($id);
        $helper->delete();

        $logger->log(ActivityLog::HELPER_CHANGED, 'Helfer gelöscht: '.$helper->name, $helper);

        if ($this->editingId === $id) {
            $this->resetForm();
        }
    }

    /**
     * Helferkarte(n) im Scheckkartenformat; ohne ID alle aktiven Helfer.
     */
    public function downloadCards(?int $id = null): StreamedResponse
    {
        $helpers = $id
            ? collect([$this->managed($id)])
            : Helper::query()->visibleTo($this->user())->where('is_active', true)->orderBy('name')->get();

        $cards = $helpers->map(fn (Helper $helper) => [
            'name' => $helper->name,
            'club' => Club::isMulti() ? Club::resolve($helper->club_id)->name : null,
            'code' => $helper->code,
            'allowance' => $this->allowanceText($helper),
            // SVG: braucht im Gegensatz zu PNG kein imagick
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(
                (string) QrCode::format('svg')->size(300)->margin(1)->errorCorrection('M')->generate($helper->code)
            ),
        ]);

        $pdf = Pdf::loadView('admin.helpers.cards-pdf', ['cards' => $cards])->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn () => print($pdf->output()),
            $id ? 'helferkarte-'.$id.'.pdf' : 'helferkarten.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    private function allowanceText(Helper $helper): string
    {
        return match ($helper->allowance_type) {
            Helper::ALLOWANCE_AMOUNT => number_format((float) $helper->daily_allowance, 2, ',', '.').' € pro Tag',
            Helper::ALLOWANCE_ITEMS => $helper->allowances
                ->map(fn ($a) => $a->quantity.'× '.($a->productGroup?->name ?? ''))
                ->implode(', ').' pro Tag',
            default => 'Verpflegung frei',
        };
    }

    /**
     * Produktgruppen für das Stück-Kontingent.
     *
     * @return Collection<int, ProductGroup>
     */
    private function groups(): Collection
    {
        return ProductGroup::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    public function render()
    {
        $helperService = app(HelperService::class);

        $helpers = Helper::query()
            ->visibleTo($this->user())
            ->with('allowances.productGroup')
            ->when($this->search !== '', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($this->search).'%']))
            ->orderBy('name')
            ->get();

        return view('livewire.admin.helpers.index', [
            'helpers' => $helpers,
            'remaining' => $helpers->mapWithKeys(fn (Helper $helper) => [$helper->id => $helperService->remainingLabel($helper)]),
            'allowanceTexts' => $helpers->mapWithKeys(fn (Helper $helper) => [$helper->id => $this->allowanceText($helper)]),
            'groups' => $this->groups(),
            'clubs' => $this->user()->restrictedClub() ? collect() : Club::ordered(),
            'isMulti' => Club::isMulti(),
        ])->layout('components.layouts.app');
    }
}
