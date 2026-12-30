<?php

namespace App\Livewire\Admin\Clubs;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\CardPayment;
use App\Models\CardReader;
use App\Models\Club;
use App\Models\Device;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Table;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ClubOperation;
use Livewire\Component;

/**
 * Vereine, die das System nutzen. Gesamt-Admins legen Vereine an und
 * bearbeiten alle; Vereins-Admins nur den eigenen.
 */
class Index extends Component
{
    use ClubAdminOnly;

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $shortName = '';

    public string $color = '';

    public string $email = '';

    public string $receiptTitle = '';

    public string $receiptIntro = '';

    /** Umsatzsteuer auf Belegen und in Berichten ausweisen. */
    public bool $vatLiable = false;

    public string $vatId = '';

    public string $address = '';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'shortName' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'email' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach (self::addresses((string) $value) as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $fail("„{$address}“ ist keine gültige E-Mail-Adresse.");
                    }
                }
            }],
            'receiptTitle' => ['nullable', 'string', 'max:255'],
            'receiptIntro' => ['nullable', 'string', 'max:1000'],
            'vatLiable' => ['boolean'],
            'vatId' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z]{2}[A-Za-z0-9 ]{2,28}$/'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'Name',
            'shortName' => 'Kurzname',
            'color' => 'Farbe',
            'email' => 'E-Mail',
            'receiptTitle' => 'Überschrift',
            'receiptIntro' => 'Vortext',
            'vatId' => 'UID-Nummer',
            'address' => 'Anschrift',
        ];
    }

    /**
     * @return list<string>
     */
    public static function addresses(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $value) ?: [])));
    }

    public function create(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $club = Club::query()->findOrFail($id);

        abort_unless(auth()->user()->canManageClub($club), 403);

        $this->resetErrorBag();
        $this->editingId = $club->id;
        $this->name = $club->name;
        $this->shortName = (string) $club->short_name;
        $this->color = (string) $club->color;
        $this->email = (string) $club->email;
        $this->receiptTitle = (string) $club->receipt_title;
        $this->receiptIntro = (string) $club->receipt_intro;
        $this->vatLiable = (bool) $club->vat_liable;
        $this->vatId = (string) $club->vat_id;
        $this->address = (string) $club->address;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(ActivityLogger $logger): void
    {
        $user = auth()->user();

        if ($this->editingId === null) {
            abort_unless($user->isAdmin(), 403);
        } else {
            abort_unless($user->canManageClub($this->editingId), 403);
        }

        $this->validate();

        $data = [
            'name' => trim($this->name),
            'short_name' => trim($this->shortName) ?: null,
            'color' => $this->color !== '' ? strtolower($this->color) : null,
            'email' => implode(', ', self::addresses($this->email)) ?: null,
            'receipt_title' => trim($this->receiptTitle) ?: null,
            'receipt_intro' => trim($this->receiptIntro) ?: null,
            'vat_liable' => $this->vatLiable,
            'vat_id' => strtoupper(str_replace(' ', '', trim($this->vatId))) ?: null,
            'address' => trim($this->address) ?: null,
        ];

        if ($this->editingId !== null) {
            $club = Club::query()->findOrFail($this->editingId);
            $club->update($data);

            $logger->log(ActivityLog::SETTINGS_UPDATED, "Verein „{$club->name}“ bearbeitet", $club);
        } else {
            $club = Club::query()->create($data + [
                'is_default' => false,
                'sort_order' => (int) Club::query()->max('sort_order') + 1,
            ]);

            $logger->log(ActivityLog::SETTINGS_UPDATED, "Verein „{$club->name}“ angelegt", $club);
        }

        $this->resetForm();

        session()->flash('clubSaved', 'Verein gespeichert.');
    }

    /**
     * „Wer kassiert heute?“: ein Verein allein oder alle (null).
     */
    public function switchTo(?int $id, ClubOperation $operation): void
    {
        $this->resetErrorBag();

        try {
            $operation->switchTo($id === null ? null : Club::query()->findOrFail($id), auth()->user());
        } catch (\RuntimeException $exception) {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $exception instanceof \Illuminate\Database\RecordsNotFoundException) {
                throw $exception;
            }

            $this->addError('switch', $exception->getMessage());
        }
    }

    /**
     * Verein an der Kasse ein-/ausblenden. Nur Artikel aktiver Vereine
     * erscheinen an Kasse und Self Order; ist genau einer aktiv, kassiert
     * auch nur er (eigene Veranstaltung).
     */
    public function toggleActive(int $id, ActivityLogger $logger): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $club = Club::query()->findOrFail($id);

        if ($club->is_active && Club::active()->count() <= 1) {
            $this->addError('delete', 'Mindestens ein Verein muss aktiv bleiben.');

            return;
        }

        $club->update(['is_active' => ! $club->is_active]);

        $logger->log(
            ActivityLog::SETTINGS_UPDATED,
            "Verein „{$club->name}“ ".($club->is_active ? 'aktiviert' : 'pausiert'),
            $club,
        );
    }

    public function delete(int $id, ActivityLogger $logger): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $club = Club::query()->findOrFail($id);

        if ($club->is_default) {
            $this->addError('delete', 'Der Standardverein kann nicht gelöscht werden.');

            return;
        }

        /*
         * Umsätze und Zahlungen bleiben dem Verein zugeordnet. Ein
         * Löschen würde sie stillschweigend dem Standardverein zuschlagen.
         */
        $history = \App\Models\CashRegister::query()->where('club_id', $club->id)->exists()
            || OrderItem::query()->where('club_id', $club->id)->exists()
            || Payment::query()->where('club_id', $club->id)->exists()
            || CardPayment::query()->where('club_id', $club->id)->exists();

        if ($history) {
            $this->addError('delete', "„{$club->name}“ hat bereits Umsätze oder Zahlungen und kann nicht gelöscht werden.");

            return;
        }

        $inUse = collect([
            'Produktgruppen' => ProductGroup::query()->where('club_id', $club->id)->count(),
            'Kategorien' => ProductCategory::query()->where('club_id', $club->id)->count(),
            'Geräte' => Device::query()->where('club_id', $club->id)->count(),
            'Kartenterminals' => CardReader::query()->where('club_id', $club->id)->count(),
            'Tische' => Table::query()->where('club_id', $club->id)->count(),
            'Benutzer' => User::query()->where('club_id', $club->id)->count(),
        ])->filter();

        if ($inUse->isNotEmpty()) {
            $this->addError('delete', "„{$club->name}“ ist noch zugeordnet: "
                .$inUse->map(fn (int $count, string $label) => "{$count} {$label}")->implode(', ')
                .'. Bitte zuerst umstellen.');

            return;
        }

        $logger->log(ActivityLog::SETTINGS_UPDATED, "Verein „{$club->name}“ gelöscht");

        $club->delete();

        if ($this->editingId === $id) {
            $this->resetForm();
        }
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'showForm', 'name', 'shortName', 'color', 'email', 'receiptTitle', 'receiptIntro', 'vatLiable', 'vatId', 'address']);
        $this->resetErrorBag();
    }

    public function render()
    {
        $user = auth()->user();

        $clubs = $user->isAdmin()
            ? Club::ordered()
            : Club::ordered()->where('id', Club::resolveId($user->club_id))->values();

        return view('livewire.admin.clubs.index', [
            'clubs' => $clubs,
            'canCreate' => $user->isAdmin(),
            'openOrders' => Club::isMulti() ? app(ClubOperation::class)->openOrders() : 0,
            'isMulti' => Club::isMulti(),
            'active' => Club::active(),
            'single' => Club::single(),
        ])->layout('components.layouts.app');
    }
}
