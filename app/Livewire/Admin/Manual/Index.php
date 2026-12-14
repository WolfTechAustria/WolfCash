<?php

namespace App\Livewire\Admin\Manual;

use App\Services\UserManual;
use Livewire\Component;

/**
 * Anleitung und Dokumentation aller Funktionen, gerendert aus
 * docs/admin/ADMIN-ANLEITUNG.md (siehe App\Services\UserManual).
 */
class Index extends Component
{
    public function render(UserManual $manual)
    {
        return view('livewire.admin.manual.index', [
            'manual' => $manual->contents(),
        ])->layout('components.layouts.app');
    }
}
