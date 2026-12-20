<?php

namespace App\Livewire\Admin\Tables;

use App\Livewire\Concerns\AdminOnly;
use Livewire\Component;
use App\Models\Club;
use App\Models\Printer;
use App\Models\Setting;
use App\Models\Table;
use App\Services\TableOrderSessionService;

class Index extends Component
{
    use AdminOnly;

    public string $number = '';
    public string $name = '';
    public bool $isStationary = false;

    public ?int $qrTableId = null;

    public ?string $qrTableNumber = null;

    public ?string $qrUrl = null;

    public bool $qrModalOpen = false;

    protected function rules(): array
    {
        return [
            'number' => 'required|max:20',
            'name' => 'nullable|max:255',
        ];
    }

    public function showQr(
        int $tableId,
        TableOrderSessionService $sessionService
    ): void {
        $table = Table::findOrFail(
            $tableId
        );

        $result =
            $sessionService->getOrCreate(
                $table
            );

        $this->qrTableId =
            $table->id;

        $this->qrTableNumber =
            (string) $table->number;

        $this->qrUrl =
            $result['url'];

        $this->qrModalOpen =
            true;
    }

    public function closeQr(): void
    {
        $this->qrModalOpen =
            false;

        $this->qrTableId =
            null;

        $this->qrTableNumber =
            null;

        $this->qrUrl =
            null;
    }

    public function regenerateQr(
        int $tableId,
        TableOrderSessionService $sessionService
    ): void {
        $table = Table::findOrFail(
            $tableId
        );

        $result =
            $sessionService->regenerate(
                $table
            );

        $this->qrTableId =
            $table->id;

        $this->qrTableNumber =
            (string) $table->number;

        $this->qrUrl =
            $result['url'];

        $this->qrModalOpen =
            true;
    }

    public function toggleSelfOrder(
        int $tableId
    ): void {
        $table = Table::findOrFail(
            $tableId
        );

        $table->update([
            'self_order_enabled' =>
                ! $table->self_order_enabled,
        ]);

        $this->ensureQrCodes();
    }

    /*
     * Ist die Selbstbestellung aktiv, bekommt jeder Tisch mit
     * Selbstbestellung sofort einen QR-Code.
     */
    private function ensureQrCodes(): void
    {
        if (Setting::selfOrderingEnabled()) {
            app(TableOrderSessionService::class)->ensureForSelfOrderTables();
        }
    }

    public function toggleStationary(
        int $tableId
    ): void {
        $table = Table::findOrFail(
            $tableId
        );

        $table->update([
            'is_stationary' =>
                ! $table->is_stationary,
        ]);
    }

    public function togglePickupNumbers(int $tableId): void
    {
        $table = Table::findOrFail($tableId);

        $table->update(['pickup_numbers' => ! $table->pickup_numbers]);
    }

    public function setPrinter(int $tableId, ?string $printerId): void
    {
        $printerId = $printerId === null || $printerId === ''
            ? null
            : Printer::query()->findOrFail((int) $printerId)->id;

        Table::query()
            ->where('is_stationary', true)
            ->findOrFail($tableId)
            ->update(['printer_id' => $printerId]);
    }

    /**
     * Verein, der die Online-Zahlungen der Self-Order dieses Tisches
     * kassiert. Leer = wie in den Einstellungen (Self-Order). Hier wird
     * bewusst die echte ID gespeichert, auch für den Standardverein.
     */
    public function setClub(int $tableId, ?string $clubId): void
    {
        $clubId = $clubId === null || $clubId === ''
            ? null
            : Club::query()->findOrFail((int) $clubId)->id;

        Table::query()
            ->findOrFail($tableId)
            ->update(['club_id' => $clubId]);
    }

    public function save()
    {
        $this->validate();

        Table::create([
            'number' => $this->number,
            'name' => $this->name,
            'status' => 'free',
            'self_order_enabled' => true,
            'is_stationary' => $this->isStationary,
        ]);

        $this->ensureQrCodes();

        $this->reset([
            'number',
            'name',
            'isStationary',
        ]);
    }

    public function delete(int $id)
    {
        Table::findOrFail($id)->delete();
    }

    public function render()
    {
        return view('livewire.admin.tables.index', [
            'tables' => Table::query()
                ->with('activeTableOrderSession')
                // Belegt = offene Tischrechnung, wie in der Kasse und der Übersicht.
                ->withExists('openOrder')
                ->orderBy('number')
                ->get(),

            'printers' => Printer::query()
                ->orderBy('name')
                ->get(),

            'defaultStationaryPrinter' => Printer::find(Setting::stationaryPrinterId()),

            'clubs' => Club::isMulti() ? Club::ordered() : collect(),

            'selfOrderClub' => Club::resolve(Setting::selfOrderClubId()),
        ])->layout('components.layouts.app');
    }
}
