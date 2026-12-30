<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'club_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /*
     * Voller Zugriff, inkl. Konfiguration, Benutzer, Zahlungsanbieter.
     */
    public const ROLE_ADMIN = 'admin';

    /*
     * Betrieb: Kasse, Bestellungen, Stornos, Abrechnungen, Druckjobs.
     */
    public const ROLE_STAFF = 'staff';

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_STAFF => 'Mitarbeiter',
        ];
    }

    /**
     * Gesamt-Admin: Admin ohne Vereinszuordnung, darf alles.
     */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN && $this->club_id === null;
    }

    /**
     * Vereins-Admin: verwaltet nur Vereinsdaten und SumUp des eigenen
     * Vereins, Berichte nur für den eigenen Verein.
     */
    public function isClubAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN && $this->club_id !== null;
    }

    /**
     * Gesamt-Admin oder Vereins-Admin.
     */
    public function isAnyAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Auf einen Verein eingeschränkter Benutzer (Admin oder Mitarbeiter):
     * sieht Berichte und Abschlüsse nur für diesen Verein.
     */
    public function restrictedClub(): ?Club
    {
        return $this->club_id !== null ? Club::resolve($this->club_id) : null;
    }

    /**
     * Vereins-Benutzer, während sein Verein pausiert ist: Ein anderer
     * Verein kassiert, der Betrieb (Kasse, Küche, Nachrichten,
     * Trainingsmodus) geht ihn dann nichts an.
     */
    public function isClubPaused(): bool
    {
        return $this->restrictedClub()?->is_active === false;
    }

    /**
     * Darf Vereinsdaten und SumUp dieses Vereins verwalten?
     */
    public function canManageClub(Club|int|null $club): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->isClubAdmin()
            && Club::resolveId($this->club_id) === Club::resolveId($club);
    }

    /**
     * Darf Berichte dieses Vereins sehen? Benutzer ohne Verein sehen alle.
     */
    public function canSeeClub(Club|int|null $club): bool
    {
        return $this->club_id === null
            || Club::resolveId($this->club_id) === Club::resolveId($club);
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Eingeladen, hat aber noch kein Passwort vergeben.
     */
    public function hasPendingInvitation(): bool
    {
        return $this->invited_at !== null;
    }

    public function roleLabel(): string
    {
        if ($this->isClubAdmin()) {
            return 'Vereins-Admin';
        }

        return self::roleLabels()[$this->role] ?? $this->role;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
