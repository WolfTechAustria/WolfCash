<?php

namespace App\Livewire\Admin\Printers;

use App\Livewire\Concerns\AdminOnly;
use App\Jobs\DiscoverPrintersJob;
use App\Models\CloudPrintDocument;
use App\Models\Printer;
use App\Models\PrinterDiscoveryScan;
use App\Services\PrinterNetworkScanner;
use App\Services\PrinterTestService;
use App\Services\ServerNetwork;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

class Index extends Component
{
    use AdminOnly;

    public string $name = '';

    public string $connection_type = Printer::CONNECTION_NETWORK;

    public string $ip_address = '';

    public int $port = 9100;

    public bool $is_active = true;

    public string $print_trigger = Printer::PRINT_TRIGGER_IMMEDIATE;

    public ?int $editingId = null;

    public string $scanCidr = '';

    public ?int $activeScanId = null;

    /*
     * Adresse des Servers im lokalen Netz, zur Anzeige neben dem
     * vorbelegten Suchbereich.
     */
    public ?string $serverIp = null;

    public function mount(ServerNetwork $network): void
    {
        $detected = $network->detect(request()->server('SERVER_ADDR'));

        $this->serverIp = $detected['ip'] ?? null;
        $this->scanCidr = $detected['cidr'] ?? '';
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'connection_type' => [
                'required',
                Rule::in(Printer::CONNECTION_TYPES),
            ],

            'ip_address' => [
                'nullable',
                'ip',
            ],

            'port' => [
                'required',
                'integer',
                'min:1',
                'max:65535',
            ],

            'is_active' => [
                'boolean',
            ],

            'print_trigger' => [
                'required',
                Rule::in([
                    Printer::PRINT_TRIGGER_IMMEDIATE,
                    Printer::PRINT_TRIGGER_ON_JOB_COMPLETE,
                    Printer::PRINT_TRIGGER_ON_ITEM_COMPLETE,
                ]),
            ],
        ];
    }

    public function save(): void
    {
        $data = $this->validate();

        /*
         * Ein leeres Eingabefeld sauber als NULL speichern.
         */
        $data['ip_address'] = $data['ip_address'] !== ''
            ? $data['ip_address']
            : null;

        /*
         * Cloud-Drucker (CloudPRNT, Epson SDP) werden nicht über IP/Port
         * angesprochen.
         */
        if (in_array($data['connection_type'], Printer::CLOUD_CONNECTION_TYPES, true)) {
            $data['ip_address'] = null;
        }

        if ($this->editingId !== null) {
            Printer::findOrFail($this->editingId)
                ->update($data);
        } else {
            Printer::create($data);
        }

        $this->resetForm();

        session()->flash(
            'success',
            'Drucker erfolgreich gespeichert.'
        );
    }

    public function edit(int $id): void
    {
        $printer = Printer::findOrFail($id);

        $this->editingId = $printer->id;
        $this->name = $printer->name;
        $this->connection_type = $printer->connection_type ?: Printer::CONNECTION_NETWORK;
        $this->ip_address = $printer->ip_address ?? '';
        $this->port = (int) ($printer->port ?: 9100);
        $this->is_active = (bool) $printer->is_active;

        $this->print_trigger = $printer->print_trigger
            ?? Printer::PRINT_TRIGGER_IMMEDIATE;

        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $printer = Printer::findOrFail($id);

        $printer->update([
            'is_active' => ! $printer->is_active,
        ]);
    }

    public function delete(int $id): void
    {
        $printer = Printer::query()
            ->withCount('categories')
            ->findOrFail($id);

        if ($printer->categories_count > 0) {
            $this->addError(
                'delete',
                'Dieser Drucker kann nicht gelöscht werden, solange Kategorien zugeordnet sind.'
            );

            return;
        }

        $printer->delete();

        if ($this->editingId === $id) {
            $this->resetForm();
        }

        session()->flash(
            'success',
            'Drucker erfolgreich gelöscht.'
        );
    }

    public function startScan(PrinterNetworkScanner $scanner): void
    {
        $this->validate([
            'scanCidr' => ['required', 'string'],
        ]);

        try {
            /*
             * Validiert die CIDR-Angabe (Format + max. Host-Anzahl)
             * bereits hier, damit der Fehler sofort in der UI erscheint
             * statt erst im Hintergrund-Job.
             */
            $scanner->hostsInCidr($this->scanCidr);
        } catch (Throwable $exception) {
            $this->addError('scanCidr', $exception->getMessage());

            return;
        }

        $scan = PrinterDiscoveryScan::create([
            'subnet_cidr' => $this->scanCidr,
            'port' => 9100,
            'status' => PrinterDiscoveryScan::STATUS_PENDING,
        ]);

        $this->activeScanId = $scan->id;

        DiscoverPrintersJob::dispatch($scan->id)->afterCommit();
    }

    public function useDiscoveredPrinter(string $ip, int $port): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->connection_type = Printer::CONNECTION_NETWORK;
        $this->ip_address = $ip;
        $this->port = $port;
        $this->is_active = true;
        $this->print_trigger = Printer::PRINT_TRIGGER_IMMEDIATE;
        $this->resetValidation();
    }

    public function testPrinter(int $printerId): void
    {
        $printer = Printer::findOrFail($printerId);

        try {
            app(PrinterTestService::class)
                ->printTest($printer);

            session()->flash(
                'success',
                $printer->isCloud()
                    ? "Testdruck für '{$printer->name}' bereitgelegt. Der Drucker holt ihn bei der nächsten Abfrage ab."
                    : "Testdruck an '{$printer->name}' erfolgreich gesendet."
            );
        } catch (Throwable $exception) {
            report($exception);

            session()->flash(
                'error',
                $exception->getMessage()
            );
        }
    }

    private function resetForm(): void
    {
        $this->reset([
            'name',
            'connection_type',
            'ip_address',
            'editingId',
        ]);

        $this->port = 9100;
        $this->is_active = true;

        $this->print_trigger =
            Printer::PRINT_TRIGGER_IMMEDIATE;

        $this->resetValidation();
    }

    public function render()
    {
        return view(
            'livewire.admin.printers.index',
            [
                'printers' => Printer::query()
                    ->withCount([
                        'cloudDocuments as cloud_waiting_count' => fn ($query) => $query->whereIn('status', [
                            CloudPrintDocument::STATUS_QUEUED,
                            CloudPrintDocument::STATUS_DELIVERED,
                        ]),
                    ])
                    ->with(['cloudDocuments' => fn ($query) => $query
                        ->where('status', CloudPrintDocument::STATUS_FAILED)
                        ->where('updated_at', '>', now()->subDay())
                        ->latest('updated_at')
                        ->limit(1)])
                    ->orderBy('name')
                    ->get(),

                'activeScan' => $this->activeScanId
                    ? PrinterDiscoveryScan::find($this->activeScanId)
                    : null,
            ]
        )->layout('components.layouts.app');
    }
}
