<?php

namespace App\Livewire\Admin\Users;

use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/**
 * Verwaltung der Benutzer und ihrer Rollen (Admin / Mitarbeiter).
 * Es bleibt immer mindestens ein Admin.
 */
class Index extends Component
{
    use AdminOnly;

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $email = '';

    public string $role = User::ROLE_STAFF;

    public string $password = '';

    public string $password_confirmation = '';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(array_keys(User::roleLabels()))],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            /*
             * Beim Bearbeiten optional: leer lassen behält das
             * bisherige Passwort.
             */
            'password' => [
                $this->editingId ? 'nullable' : 'required',
                'confirmed',
                Password::min(8),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'email.unique' => 'Diese E-Mail-Adresse wird bereits verwendet.',
            'password.confirmed' => 'Die Passwörter stimmen nicht überein.',
        ];
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $user = User::findOrFail($id);

        $this->resetForm();

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(ActivityLogger $logger): void
    {
        $this->email = mb_strtolower(trim($this->email));
        $this->name = trim($this->name);

        $this->validate();

        $data = [
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
        ];

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            $before = $user->only(['name', 'email', 'role']);

            $demoted = $user->isAdmin() && $this->role !== User::ROLE_ADMIN;

            if ($demoted && $user->id === auth()->id()) {
                $this->addError('role', 'Du kannst dir die Admin-Rolle nicht selbst entziehen.');

                return;
            }

            $saved = DB::transaction(function () use ($user, $data, $demoted): bool {
                /*
                 * Unter Sperre zählen, damit nicht zwei gleichzeitige
                 * Änderungen gemeinsam den letzten Admin entfernen.
                 */
                if ($demoted && $this->otherAdminCount($user->id) === 0) {
                    return false;
                }

                $user->update($data);

                return true;
            });

            if (! $saved) {
                $this->addError('role', 'Es muss mindestens ein Admin bleiben.');

                return;
            }

            $changed = array_keys(array_diff_assoc($user->only(['name', 'email', 'role']), $before));

            if ($this->password !== '') {
                $changed[] = 'password';
            }

            $logger->log(
                ActivityLog::USER_UPDATED,
                'Benutzer geändert: '.$user->name
                    .($changed !== [] ? ' ('.implode(', ', $changed).')' : ''),
                $user,
                ['changed' => $changed],
            );

            $message = 'Benutzer '.$user->name.' wurde gespeichert.';
        } else {
            $user = User::create($data);

            $logger->log(
                ActivityLog::USER_CREATED,
                'Benutzer angelegt: '.$user->name.' ('.$user->email.')',
                $user,
            );

            $message = 'Benutzer '.$user->name.' wurde angelegt.';
        }

        $this->resetForm();

        session()->flash('userSaved', $message);
    }

    public function delete(int $id, ActivityLogger $logger): void
    {
        $this->resetErrorBag('delete');

        if ($id === auth()->id()) {
            $this->addError('delete', 'Du kannst dich nicht selbst löschen.');

            return;
        }

        $deleted = DB::transaction(function () use ($id): ?User {
            /*
             * Unter Sperre zählen, damit zwei gleichzeitige Löschungen
             * nicht gemeinsam den letzten Benutzer entfernen.
             */
            $users = User::query()->lockForUpdate()->get(['id', 'name', 'email', 'role']);

            $user = $users->firstWhere('id', $id);

            if (! $user || $users->count() <= 1) {
                return null;
            }

            // Der letzte Admin bleibt.
            if ($user->isAdmin() && $users->filter->isAdmin()->count() <= 1) {
                return null;
            }

            /*
             * Offene Sitzungen beenden, sonst bliebe ein gelöschter
             * Benutzer bis zum Ablauf der Session angemeldet.
             */
            DB::table('sessions')->where('user_id', $user->id)->delete();

            User::query()->whereKey($user->id)->delete();

            return $user;
        });

        if (! $deleted) {
            $this->addError('delete', 'Der letzte Benutzer bzw. der letzte Admin kann nicht gelöscht werden.');

            return;
        }

        if ($this->editingId === $deleted->id) {
            $this->resetForm();
        }

        $logger->log(
            ActivityLog::USER_DELETED,
            'Benutzer gelöscht: '.$deleted->name.' ('.$deleted->email.')',
            properties: ['user_id' => $deleted->id, 'email' => $deleted->email],
        );

        session()->flash('userSaved', 'Benutzer '.$deleted->name.' wurde gelöscht.');
    }

    private function otherAdminCount(int $exceptUserId): int
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->whereKeyNot($exceptUserId)
            ->lockForUpdate()
            ->get(['id'])
            ->count();
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'showForm',
            'name',
            'email',
            'role',
            'password',
            'password_confirmation',
        ]);

        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.users.index', [
            'users' => User::query()
                ->orderBy('name')
                ->get(),
        ])->layout('components.layouts.app');
    }
}
