<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Jobs\DiscoverPrintersJob;
use App\Livewire\Concerns\AdminOnly;
use App\Models\Printer;
use App\Models\PrinterDiscoveryScan;
use App\Services\PrinterNetworkScanner;
use App\Services\PrinterTestService;
use App\Services\ServerNetwork;
use App\Services\SetupProgress;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Drucker suchen, anlegen und mit einem Testdruck prüfen.
 */
class Printers extends Step
{
    use AdminOnly;

    public string $name = '';

    public string $connection = Printer::CONNECTION_NETWORK;

    public string $ip = '';

    public string $scanCidr = '';

    #[Locked]
    public ?int $scanId = null;

    /** Zuletzt getesteter Drucker: „Kam der Bon heraus?“ */
    #[Locked]
    public ?int $testedId = null;

    #[Locked]
    public string $testError = '';

    /** Antwort auf die Frage (null = noch offen). */
    public ?bool $testArrived = null;

    protected function key(): string
    {
        return SetupProgress::PRINTERS;
    }

    public function mount(ServerNetwork $network): void
    {
        $this->scanCidr = $network->detect(request()->server('SERVER_ADDR'))['cidr'] ?? '';
    }

    protected function persist(): void
    {
        if (trim($this->name) !== '' || trim($this->ip) !== '') {
            $this->add();
        }
    }

    public function add(): void
    {
        $network = $this->connection === Printer::CONNECTION_NETWORK;

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'connection' => ['required', Rule::in(Printer::CONNECTION_TYPES)],
            'ip' => [Rule::requiredIf($network), 'nullable', 'ip'],
        ], attributes: ['name' => 'Name', 'connection' => 'Anschluss', 'ip' => 'IP-Adresse']);

        Printer::create([
            'name' => trim($this->name),
            'connection_type' => $this->connection,
            'ip_address' => $network ? $this->ip : null,
            'port' => 9100,
            'is_active' => true,
            'print_trigger' => Printer::PRINT_TRIGGER_IMMEDIATE,
        ]);

        $this->reset(['name', 'connection', 'ip']);
    }

    public function startScan(PrinterNetworkScanner $scanner): void
    {
        try {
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

        $this->scanId = $scan->id;

        DiscoverPrintersJob::dispatch($scan->id)->afterCommit();
    }

    public function useFound(string $ip): void
    {
        $this->connection = Printer::CONNECTION_NETWORK;
        $this->ip = $ip;
        $this->resetValidation();
    }

    public function test(int $id, PrinterTestService $tests): void
    {
        $printer = Printer::query()->findOrFail($id);

        $this->testedId = $printer->id;
        $this->testArrived = null;
        $this->testError = '';

        try {
            $tests->printTest($printer);
        } catch (Throwable $exception) {
            report($exception);

            $this->testError = $exception->getMessage();
            $this->testArrived = false;
        }
    }

    public function render()
    {
        $printers = Printer::query()->orderBy('name')->get();

        return view('livewire.admin.setup.steps.printers', [
            'printers' => $printers,
            'tested' => $printers->firstWhere('id', $this->testedId),
            'scan' => $this->scanId ? PrinterDiscoveryScan::find($this->scanId) : null,
        ]);
    }
}
