<?php

namespace App\Livewire\Admin\ProductGroups;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\Club;
use App\Models\ProductGroup;
use App\Models\User;
use Livewire\Component;

/**
 * Produktgruppen. Gesamt-Admins verwalten alle (gemeinsam oder je
 * Verein), Vereins-Admins sehen gemeinsame und bearbeiten nur eigene.
 */
class Index extends Component
{
    use ClubAdminOnly;

    public string $name = '';

    /** Verein der Gruppe ('' = gemeinsam), nur für Gesamt-Admins wählbar. */
    public string $clubId = '';

    public ?int $editingId = null;

    protected function rules(): array
    {
        return [
            'name' => 'required|max:255',
            'clubId' => 'nullable|exists:clubs,id',
        ];
    }

    private function user(): User
    {
        return auth()->user();
    }

    private function editable(int $id): ProductGroup
    {
        $group = ProductGroup::query()->usableBy($this->user())->findOrFail($id);

        abort_unless($group->isEditableBy($this->user()), 403, 'Gemeinsame Gruppen verwaltet der Gesamt-Admin.');

        return $group;
    }

    /**
     * Vereins-Admins legen immer Gruppen ihres Vereins an.
     */
    private function targetClubId(): ?int
    {
        $club = $this->user()->restrictedClub();

        if ($club) {
            return $club->id;
        }

        return $this->clubId !== '' ? (int) $this->clubId : null;
    }

    public function save(): void
    {
        $this->validate();

        $data = [
            'name' => $this->name,
            'club_id' => $this->targetClubId(),
        ];

        if ($this->editingId) {
            $this->editable($this->editingId)->update($data);
        } else {
            ProductGroup::create($data + [
                'sort_order' => (int) ProductGroup::max('sort_order') + 1,
            ]);
        }

        $this->reset(['name', 'clubId', 'editingId']);
    }

    public function edit(int $id): void
    {
        $group = $this->editable($id);

        $this->editingId = $group->id;
        $this->name = $group->name;
        $this->clubId = (string) ($group->club_id ?? '');
    }

    /**
     * @param array<int, int|string> $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $editable = ProductGroup::query()
            ->usableBy($this->user())
            ->whereKey($orderedIds)
            ->get()
            ->filter(fn (ProductGroup $group) => $group->isEditableBy($this->user()))
            ->modelKeys();

        foreach ($orderedIds as $index => $id) {
            if (in_array((int) $id, $editable, true)) {
                ProductGroup::whereKey($id)->update(['sort_order' => $index]);
            }
        }
    }

    public function delete(int $id): void
    {
        $group = $this->editable($id)->loadCount('categories');

        if ($group->categories_count > 0) {
            $this->addError('delete', 'Diese Produktgruppe kann nicht gelöscht werden, solange Kategorien zugeordnet sind.');
            return;
        }

        $group->delete();
    }

    public function render()
    {
        $user = $this->user();

        return view('livewire.admin.product-groups.index', [
            'groups' => ProductGroup::query()
                ->with('club')
                ->usableBy($user)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'user' => $user,
            'clubs' => Club::isMulti() && $user->isAdmin() ? Club::ordered() : collect(),
            'showClub' => Club::isMulti(),
        ])->layout('components.layouts.app');
    }
}
