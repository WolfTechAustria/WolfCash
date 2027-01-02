<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Enums\PrintTextSize;
use App\Livewire\Concerns\AdminOnly;
use App\Models\Printer;
use App\Models\Setting;
use App\Services\SettingsWriter;
use App\Services\SetupProgress;
use Illuminate\Validation\Rule;

/**
 * Was wann auf welchem Drucker herauskommt.
 */
class Printing extends Step
{
    use AdminOnly;

    public bool $automatic = true;

    public bool $reprint = true;

    public ?int $receiptPrinterId = null;

    public ?int $stationaryPrinterId = null;

    public string $tableSize = 'normal';

    public string $productSize = 'normal';

    protected function key(): string
    {
        return SetupProgress::PRINTING;
    }

    public function mount(): void
    {
        $this->automatic = Setting::automaticReceiptPrintingEnabled();
        $this->reprint = Setting::receiptReprintingEnabled();
        $this->tableSize = Setting::printTableTextSize()->value;
        $this->productSize = Setting::printProductTextSize()->value;

        $printers = Printer::query()->pluck('id');

        // Vor der ersten Bestätigung: einziger Drucker als Vorschlag
        $suggestion = $this->isOpen() && $printers->count() === 1 ? $printers->first() : null;

        $this->receiptPrinterId = $printers->contains(Setting::receiptPrinterId())
            ? Setting::receiptPrinterId()
            : $suggestion;
        $this->stationaryPrinterId = $printers->contains(Setting::stationaryPrinterId())
            ? Setting::stationaryPrinterId()
            : $suggestion;
    }

    protected function persist(): void
    {
        $this->validate([
            'receiptPrinterId' => ['nullable', 'integer', Rule::exists('printers', 'id')],
            'stationaryPrinterId' => ['nullable', 'integer', Rule::exists('printers', 'id')],
            'tableSize' => ['required', Rule::enum(PrintTextSize::class)],
            'productSize' => ['required', Rule::enum(PrintTextSize::class)],
        ], attributes: [
            'receiptPrinterId' => 'Drucker',
            'stationaryPrinterId' => 'Drucker',
            'tableSize' => 'Schriftgröße',
            'productSize' => 'Schriftgröße',
        ]);

        app(SettingsWriter::class)->save([
            Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED => $this->automatic,
            Setting::RECEIPT_REPRINTING_ENABLED => $this->reprint,
            Setting::RECEIPT_PRINTER_ID => $this->receiptPrinterId,
            Setting::STATIONARY_PRINTER_ID => $this->stationaryPrinterId,
            Setting::PRINT_TABLE_TEXT_SIZE => $this->tableSize,
            Setting::PRINT_PRODUCT_TEXT_SIZE => $this->productSize,
        ]);
    }

    public function render()
    {
        return view('livewire.admin.setup.steps.printing', [
            'printers' => Printer::query()->orderBy('name')->get(),
            'sizes' => PrintTextSize::cases(),
        ]);
    }
}
