<?php

namespace App\Livewire\Admin\Rksv;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\CashRegister;
use App\Models\Club;
use App\Models\RksvReceipt;
use App\Services\ActivityLogger;
use App\Services\Rksv\RksvService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

/**
 * RKSV je Verein: Registrierkasse einrichten (A-Trust-Zugang),
 * Startbeleg, Daten für FinanzOnline, DEP-Export, Ausfälle.
 */
class Index extends Component
{
    use ClubAdminOnly;

    // Formular „Kasse einrichten“ (null = geschlossen)
    public ?int $formClubId = null;

    public string $registerId = '';

    public string $environment = CashRegister::ENV_PRODUCTION;

    public string $username = '';

    public string $password = '';

    protected function rules(): array
    {
        $existing = $this->formRegister();

        return [
            'registerId' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique('cash_registers', 'register_id')->ignore($existing?->id),
            ],
            'environment' => ['required', Rule::in([CashRegister::ENV_PRODUCTION, CashRegister::ENV_TEST])],
            'username' => ['required', 'string', 'max:100'],
            'password' => [$existing ? 'nullable' : 'required', 'string', 'max:200'],
        ];
    }

    protected function messages(): array
    {
        return [
            'registerId.regex' => 'Die Kassen-ID darf nur Buchstaben, Ziffern und Bindestriche enthalten.',
            'registerId.unique' => 'Diese Kassen-ID ist bereits vergeben.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'registerId' => 'Kassen-ID',
            'environment' => 'Umgebung',
            'username' => 'A-Trust-Benutzername',
            'password' => 'A-Trust-Passwort',
        ];
    }

    public function openForm(int $clubId): void
    {
        $club = $this->manageableClub($clubId);
        $register = CashRegister::openFor($club);

        if ($register && ! $register->isSetup()) {
            return;
        }

        $this->resetValidation();
        $this->formClubId = $club->id;
        $this->registerId = $register?->register_id ?? $this->suggestRegisterId($club);
        $this->environment = $register?->environment ?? CashRegister::ENV_PRODUCTION;
        $this->username = (string) ($register?->atrust_username ?? '');
        $this->password = '';
    }

    public function cancelForm(): void
    {
        $this->reset(['formClubId', 'registerId', 'username', 'password']);
        $this->environment = CashRegister::ENV_PRODUCTION;
    }

    public function save(RksvService $rksv, ActivityLogger $logger): void
    {
        $club = $this->manageableClub((int) $this->formClubId);
        $data = $this->validate();
        $register = $this->formRegister();

        if ($register) {
            $register->update(array_filter([
                'register_id' => strtoupper($data['registerId']),
                'environment' => $data['environment'],
                'atrust_username' => trim($data['username']),
                'atrust_password' => filled($data['password']) ? $data['password'] : null,
            ], fn ($value) => $value !== null));
        } else {
            $register = $rksv->create(
                $club,
                strtoupper($data['registerId']),
                $data['environment'],
                trim($data['username']),
                $data['password'],
            );
        }

        $logger->log(ActivityLog::RKSV, "RKSV: Kasse {$register->register_id} eingerichtet", $register);

        $this->cancelForm();
        $this->testConnection($register->id, $rksv);
    }

    public function testConnection(int $registerId, RksvService $rksv): void
    {
        $register = $this->manageableRegister($registerId);

        try {
            $rksv->loadCertificate($register);
            session()->flash('rksvMessage', "Verbindung zu A-Trust für Kasse {$register->register_id} funktioniert.");
        } catch (Throwable $exception) {
            $this->addError('rksv.'.$register->id, $exception->getMessage());
        }
    }

    public function start(int $registerId, RksvService $rksv, ActivityLogger $logger): void
    {
        $register = $this->manageableRegister($registerId);

        try {
            $receipt = $rksv->start($register);
        } catch (Throwable $exception) {
            $this->addError('rksv.'.$register->id, 'Startbeleg nicht möglich: '.$exception->getMessage());

            return;
        }

        $logger->log(ActivityLog::RKSV, "RKSV: Kasse {$register->register_id} in Betrieb genommen (Startbeleg)", $register);

        session()->flash('rksvMessage', "Kasse {$register->register_id} ist in Betrieb (Startbeleg Nr. {$receipt->receipt_number}). Jetzt bei FinanzOnline registrieren und den Startbeleg prüfen.");
    }

    public function close(int $registerId, RksvService $rksv, ActivityLogger $logger): void
    {
        $register = $this->manageableRegister($registerId);

        try {
            $receipt = $rksv->close($register);
        } catch (Throwable $exception) {
            $this->addError('rksv.'.$register->id, 'Schlussbeleg nicht möglich: '.$exception->getMessage());

            return;
        }

        $logger->log(ActivityLog::RKSV, "RKSV: Kasse {$register->register_id} außer Betrieb genommen (Schlussbeleg)", $register);

        session()->flash('rksvMessage', "Kasse {$register->register_id} ist außer Betrieb (Schlussbeleg Nr. {$receipt->receipt_number}). Bitte bei FinanzOnline abmelden.");
    }

    public function nullReceipt(int $registerId, RksvService $rksv): void
    {
        $register = $this->manageableRegister($registerId);

        if (! $register->isActive()) {
            return;
        }

        try {
            $receipt = $rksv->nullReceipt($register);
            session()->flash('rksvMessage', "Nullbeleg Nr. {$receipt->receipt_number} erstellt.");
        } catch (Throwable $exception) {
            $this->addError('rksv.'.$register->id, 'Nullbeleg nicht möglich: '.$exception->getMessage());
        }
    }

    public function recover(int $registerId, RksvService $rksv): void
    {
        $register = $this->manageableRegister($registerId);

        if ($rksv->recover($register)) {
            session()->flash('rksvMessage', "Signatur für Kasse {$register->register_id} funktioniert wieder, Sammelbeleg erstellt.");
        } else {
            $this->addError('rksv.'.$register->id, 'A-Trust ist weiterhin nicht erreichbar: '.$register->refresh()->last_error);
        }
    }

    public function markChecked(int $receiptId, ActivityLogger $logger): void
    {
        $receipt = RksvReceipt::query()->findOrFail($receiptId);
        $this->manageableRegister($receipt->cash_register_id);

        if (! in_array($receipt->type, [RksvReceipt::TYPE_START, RksvReceipt::TYPE_ANNUAL], true)) {
            return;
        }

        $receipt->update(['checked_at' => now()]);

        $logger->log(ActivityLog::RKSV, "RKSV: {$receipt->label()} Nr. {$receipt->receipt_number} als geprüft markiert", $receipt->cashRegister);
    }

    public function render()
    {
        $clubs = $this->clubs();

        $registers = CashRegister::query()
            ->withCount('receipts')
            ->orderByDesc('id')
            ->get();

        $sections = $clubs->map(function (Club $club) use ($registers) {
            $own = $registers->filter(fn (CashRegister $r) => Club::resolveId($r->club_id) === $club->id)->values();
            $open = $own->first(fn (CashRegister $r) => $r->status !== CashRegister::STATUS_CLOSED);

            return [
                'club' => $club,
                'register' => $open,
                'closed' => $own->where('status', CashRegister::STATUS_CLOSED)->values(),
                'toCheck' => $open
                    ? RksvReceipt::query()
                        ->where('cash_register_id', $open->id)
                        ->whereIn('type', [RksvReceipt::TYPE_START, RksvReceipt::TYPE_ANNUAL])
                        ->whereNull('checked_at')
                        ->orderBy('receipt_number')
                        ->get()
                    : collect(),
                'recent' => $open
                    ? RksvReceipt::query()
                        ->where('cash_register_id', $open->id)
                        ->orderByDesc('receipt_number')
                        ->limit(15)
                        ->get()
                    : collect(),
            ];
        });

        return view('livewire.admin.rksv.index', [
            'sections' => $sections,
            'isMulti' => Club::isMulti(),
            'failureHours' => (int) config('rksv.failure_report_hours', 48),
            'zda' => (string) config('rksv.zda'),
        ])->layout('components.layouts.app');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Club>
     */
    private function clubs()
    {
        $user = auth()->user();

        return Club::ordered()->filter(fn (Club $club) => $user->canManageClub($club))->values();
    }

    private function manageableClub(int $clubId): Club
    {
        $club = Club::ordered()->firstWhere('id', $clubId);

        abort_unless($club && auth()->user()->canManageClub($club), 403);

        return $club;
    }

    private function manageableRegister(int $registerId): CashRegister
    {
        $register = CashRegister::query()->findOrFail($registerId);

        abort_unless(auth()->user()->canManageClub($register->club_id), 403);

        return $register;
    }

    private function formRegister(): ?CashRegister
    {
        if ($this->formClubId === null) {
            return null;
        }

        $register = CashRegister::openFor($this->formClubId);

        return $register?->isSetup() ? $register : null;
    }

    private function suggestRegisterId(Club $club): string
    {
        $base = strtoupper(Str::limit(Str::slug($club->short_name ?: $club->name), 20, ''));
        $base = $base !== '' ? $base : 'KASSE';

        for ($i = 1; ; $i++) {
            $candidate = $base.'-'.$i;

            if (! CashRegister::query()->where('register_id', $candidate)->exists()) {
                return $candidate;
            }
        }
    }
}
