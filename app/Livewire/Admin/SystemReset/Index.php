<?php

namespace App\Livewire\Admin\SystemReset;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Services\ActivityLogger;
use App\Services\ClubResetService;
use App\Services\SystemResetService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Daten löschen: Gesamt-Admins für alle oder einen Verein, Vereins-
 * Admins nur für den eigenen (dort nur die Bereiche eines Vereins).
 */
class Index extends Component
{
    use ClubAdminOnly;

    private const CONFIRMATION_PHRASE = 'LÖSCHEN';

    public bool $resetSales = false;

    public bool $resetTables = false;

    /** Nur die Produkte, ohne Kategorien, Gruppen und Umsätze. */
    public bool $resetMenu = false;

    public bool $resetProducts = false;

    public bool $resetPrinting = false;

    public bool $resetDevices = false;

    public bool $resetSettings = false;

    public bool $resetActivityLog = false;

    public string $confirmationText = '';

    /** Gewählter Verein (null = alle), nur für Gesamt-Admins. */
    #[Locked]
    public ?int $clubId = null;

    public function pickClub(?int $id): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_if($id !== null && ! Club::ordered()->contains('id', $id), 404);

        $this->clubId = $id;
        $this->resetErrorBag();
        $this->deselectAll();
    }

    /**
     * Verein, dessen Daten gelöscht werden; null = ganzes System (nur
     * Gesamt-Admins). Ein inzwischen gelöschter Verein darf nie zu
     * „alle“ werden.
     */
    public function scopeClub(): ?Club
    {
        $user = auth()->user();

        if (! $user->isAdmin()) {
            return $user->restrictedClub() ?? abort(403);
        }

        if ($this->clubId === null) {
            return null;
        }

        return Club::ordered()->firstWhere('id', $this->clubId) ?? abort(404);
    }

    /**
     * Vereine zur Auswahl (leer = keine Auswahl).
     *
     * @return Collection<int, Club>
     */
    public function clubOptions(): Collection
    {
        return Club::isMulti() && auth()->user()->isAdmin() ? Club::ordered() : collect();
    }

    /**
     * Bereiche, die hier gelöscht werden dürfen.
     *
     * @return array<int, string>
     */
    public function availableCategories(): array
    {
        return $this->scopeClub() ? ClubResetService::CATEGORIES : [
            SystemResetService::CATEGORY_SALES,
            SystemResetService::CATEGORY_TABLES,
            SystemResetService::CATEGORY_MENU,
            SystemResetService::CATEGORY_PRODUCTS,
            SystemResetService::CATEGORY_PRINTING,
            SystemResetService::CATEGORY_DEVICES,
            SystemResetService::CATEGORY_SETTINGS,
            SystemResetService::CATEGORY_ACTIVITY_LOG,
        ];
    }

    /**
     * Tische/Produkte/Drucker zwingen technisch immer "Umsätze" mit
     * (siehe SystemResetService) — das wird hier sofort sichtbar in
     * der Checkbox nachgezogen, statt nur als Hinweistext daneben zu
     * stehen, damit UI-Zustand und tatsächliche Auswirkung übereinstimmen.
     */
    public function updatedResetTables(bool $value): void
    {
        if ($value && ! $this->scopeClub()) {
            $this->resetSales = true;
        }
    }

    public function updatedResetProducts(bool $value): void
    {
        if ($value) {
            $this->resetMenu = false;

            // Für einen Verein bleiben alte Verkäufe auch ohne Kategorie erhalten
            if (! $this->scopeClub()) {
                $this->resetSales = true;
            }
        }
    }

    public function updatedResetPrinting(bool $value): void
    {
        if ($value && ! $this->scopeClub()) {
            $this->resetSales = true;
        }
    }

    public function getSalesForcedProperty(): bool
    {
        return ! $this->scopeClub() && ($this->resetTables || $this->resetProducts || $this->resetPrinting);
    }

    /**
     * @return array<int, string>
     */
    public function getSelectedCategoriesProperty(): array
    {
        $selected = array_keys(array_filter([
            SystemResetService::CATEGORY_SALES => $this->resetSales,
            SystemResetService::CATEGORY_TABLES => $this->resetTables,
            SystemResetService::CATEGORY_MENU => $this->resetMenu && ! $this->resetProducts,
            SystemResetService::CATEGORY_PRODUCTS => $this->resetProducts,
            SystemResetService::CATEGORY_PRINTING => $this->resetPrinting,
            SystemResetService::CATEGORY_DEVICES => $this->resetDevices,
            SystemResetService::CATEGORY_SETTINGS => $this->resetSettings,
            SystemResetService::CATEGORY_ACTIVITY_LOG => $this->resetActivityLog,
        ]));

        return array_values(array_intersect($selected, $this->availableCategories()));
    }

    /**
     * @return array<int, string>
     */
    public function getEffectiveCategoriesProperty(): array
    {
        return $this->scopeClub()
            ? $this->selectedCategories
            : app(SystemResetService::class)->resolveCategories($this->selectedCategories);
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function getPreviewCountsProperty(): array
    {
        if ($this->effectiveCategories === []) {
            return [];
        }

        return $this->countsFor($this->effectiveCategories);
    }

    /**
     * @param  array<int, string>  $categories
     * @return array<string, array<string, int>>
     */
    private function countsFor(array $categories): array
    {
        $club = $this->scopeClub();

        return $club
            ? app(ClubResetService::class)->counts($categories, $club)
            : app(SystemResetService::class)->counts($categories);
    }

    public function getConfirmationValidProperty(): bool
    {
        return $this->confirmationText === self::CONFIRMATION_PHRASE
            && $this->selectedCategories !== [];
    }

    public function selectAll(): void
    {
        $shared = ! $this->scopeClub();

        $this->resetSales = true;
        $this->resetTables = $shared;
        // In „Produkte & Speisekarte“ enthalten
        $this->resetMenu = false;
        $this->resetProducts = true;
        $this->resetPrinting = $shared;
        $this->resetDevices = true;
        $this->resetSettings = $shared;
        $this->resetActivityLog = $shared;
    }

    public function deselectAll(): void
    {
        $this->resetSales = false;
        $this->resetTables = false;
        $this->resetMenu = false;
        $this->resetProducts = false;
        $this->resetPrinting = false;
        $this->resetDevices = false;
        $this->resetSettings = false;
        $this->resetActivityLog = false;
        $this->confirmationText = '';
    }

    public function exportData(SystemResetService $resetService): ?StreamedResponse
    {
        if ($this->effectiveCategories === []) {
            $this->addError(
                'reset',
                'Bitte mindestens einen Bereich auswählen, bevor Daten exportiert werden.'
            );

            return null;
        }

        $club = $this->scopeClub();

        $export = $club
            ? app(ClubResetService::class)->exportData($this->effectiveCategories, $club)
            : $resetService->exportData($this->effectiveCategories);

        $filename = 'wolfcash-export-'.($club ? \Illuminate\Support\Str::slug($club->label()).'-' : '').now()->format('Y-m-d_H-i-s').'.json';

        return response()->streamDownload(
            function () use ($export): void {
                echo json_encode(
                    $export,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                );
            },
            $filename,
            ['Content-Type' => 'application/json']
        );
    }

    public function confirmReset(SystemResetService $resetService): void
    {
        $this->resetErrorBag('reset');

        if ($this->selectedCategories === []) {
            $this->addError(
                'reset',
                'Bitte mindestens einen Bereich auswählen.'
            );

            return;
        }

        if (! $this->confirmationValid) {
            $this->addError(
                'reset',
                'Bitte "'.self::CONFIRMATION_PHRASE.'" zur Bestätigung eintippen.'
            );

            return;
        }

        $categories = $this->effectiveCategories;
        $counts = $this->countsFor($categories);
        $club = $this->scopeClub();

        try {
            $club
                ? app(ClubResetService::class)->reset($categories, $club)
                : $resetService->reset($categories);

            /*
             * Erst nach erfolgreichem Reset loggen — sonst würde ein
             * fehlgeschlagener (zurückgerollter) Versuch fälschlich
             * als "durchgeführt" protokolliert.
             */
            Log::warning('System-Reset durchgeführt', [
                'user_id' => auth()->id(),
                'club_id' => $club?->id,
                'categories' => $categories,
                'counts' => $counts,
            ]);

            app(ActivityLogger::class)->log(
                ActivityLog::SYSTEM_RESET,
                ($club ? "Daten von „{$club->name}“ zurückgesetzt: " : 'System zurückgesetzt: ')
                    .implode(', ', $categories),
                $club,
                properties: [
                    'club' => $club?->name,
                    'categories' => $categories,
                    'counts' => $counts,
                ],
            );

            session()->flash(
                'success',
                'Die ausgewählten Bereiche wurden erfolgreich zurückgesetzt'.($club ? ' (nur '.$club->name.').' : '.')
            );

            $this->deselectAll();
        } catch (Throwable $exception) {
            report($exception);

            $this->addError('reset', $exception->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.admin.system-reset.index')
            ->layout('components.layouts.app');
    }
}
