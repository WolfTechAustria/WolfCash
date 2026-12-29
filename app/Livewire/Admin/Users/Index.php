<?php

namespace App\Livewire\Admin\Users;

use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PasswordResetService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/**
 * Verwaltung der Benutzer und ihrer Rollen (Admin / Mitarbeiter) sowie
 * ihres Vereins: Benutzer mit Verein sehen Berichte nur für diesen
 * Verein, Admins mit Verein sind Vereins-Admins. Es bleibt immer
 * mindestens ein Gesamt-Admin (Admin ohne Verein).
 */
class Index extends Component
{
    use AdminOnly;

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $email = '';

    public string $role = User::ROLE_STAFF;

    /** Verein ('' = alle Vereine). Gespeichert wird die echte ID. */
    public string $clubId = '';

    public string $password = '';

    public string $password_confirmation = '';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(array_keys(User::roleLabels()))],
            'clubId' => ['nullable', Rule::exists('clubs', 'id')],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            /*
             * Leer lassen: beim Bearbeiten bleibt das bisherige Passwort,
             * beim Anlegen kommt eine Einladung per E-Mail. Ohne
             * Mailserver ist es beim Anlegen Pflicht.
             */
            'password' => [
                $this->editingId || app(PasswordResetService::class)->mailAvailable()
                    ? 'required_with:password_confirmation'
                    : 'required',
                'nullable',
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
            'password.required_with' => 'Die Passwörter stimmen nicht überein.',
            'password.required' => 'Bitte ein Passwort vergeben. Eine Einladung per E-Mail ist erst möglich, wenn der E-Mail-Versand eingerichtet ist (Einstellungen → E-Mail).',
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
        $this->clubId = (string) ($user->club_id ?? '');
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(ActivityLogger $logger, PasswordResetService $passwords): void
    {
        $this->email = mb_strtolower(trim($this->email));
        $this->name = trim($this->name);

        $this->validate();

        $data = [
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'club_id' => $this->clubId !== '' ? (int) $this->clubId : null,
        ];

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            $before = $user->only(['name', 'email', 'role', 'club_id']);

            // Gesamt-Admin wird Mitarbeiter oder Vereins-Admin
            $demoted = $user->isAdmin() && ($this->role !== User::ROLE_ADMIN || $data['club_id'] !== null);

            if ($demoted && $user->id === auth()->id()) {
                $this->addError('role', 'Du kannst dir die Rolle als Gesamt-Admin nicht selbst entziehen.');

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

                // Admin hat das Passwort vergeben: Einladung ist erledigt
                if (isset($data['password'])) {
                    $user->forceFill(['invited_at' => null])->save();
                }

                return true;
            });

            if (! $saved) {
                $this->addError('role', 'Es muss mindestens ein Admin ohne Verein bleiben.');

                return;
            }

            $changed = array_keys(array_diff_assoc($user->only(['name', 'email', 'role', 'club_id']), $before));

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
            $invite = $this->password === '';

            // Bis die Person selbst eines vergibt: zufällig, kennt niemand
            $user = new User($data + ['password' => Str::random(64)]);
            $user->forceFill(['invited_at' => $invite ? now() : null])->save();


            $logger->log(
                ActivityLog::USER_CREATED,
                'Benutzer angelegt: '.$user->name.' ('.$user->email.')',
                $user,
            );

            $message = 'Benutzer '.$user->name.' wurde angelegt.';

            if ($invite) {
                if (! $passwords->sendInvitation($user, auth()->id())) {
                    $this->resetForm();
                    $this->addError('delete', $message.' Die Einladung an '.$user->email.' konnte aber nicht gesendet werden. Details stehen im Fehlerprotokoll. Mit „Einladung erneut senden“ versuchst du es noch einmal.');

                    return;
                }

                $message .= ' Die Einladung ist an '.$user->email.' unterwegs.';
            }
        }

        $this->resetForm();

        session()->flash('userSaved', $message);
    }

    /**
     * Link zum Zurücksetzen per E-Mail, statt selbst ein Passwort zu vergeben.
     * Wer noch keines hat, bekommt die Einladung noch einmal.
     */
    public function sendResetLink(int $id, PasswordResetService $reset): void
    {
        $this->resetErrorBag('delete');

        $user = User::query()->findOrFail($id);

        if (! $reset->mailAvailable()) {
            $this->addError('delete', 'Der E-Mail-Versand ist nicht eingerichtet (Einstellungen → E-Mail).');

            return;
        }

        $invited = $user->hasPendingInvitation();

        $sent = $invited
            ? $reset->sendInvitation($user, auth()->id())
            : $reset->sendLink($user->email, auth()->id());

        if (! $sent) {
            $this->addError('delete', 'Die E-Mail an '.$user->email.' konnte nicht gesendet werden. Details stehen im Fehlerprotokoll.');

            return;
        }

        session()->flash('userSaved', ($invited ? 'Einladung' : 'Link zum Zurücksetzen des Passworts').' an '.$user->email.' gesendet.');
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
            $users = User::query()->lockForUpdate()->get(['id', 'name', 'email', 'role', 'club_id']);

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
            ->whereNull('club_id')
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
            'clubId',
            'password',
            'password_confirmation',
        ]);

        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.users.index', [
            'users' => User::query()
                ->with('club')
                ->orderBy('name')
                ->get(),
            'clubs' => Club::ordered(),
            'mailAvailable' => app(\App\Services\MailSettings::class)->isConfigured(),
            'showClubs' => Club::isMulti() || User::query()->whereNotNull('club_id')->exists(),
        ])->layout('components.layouts.app');
    }
}
