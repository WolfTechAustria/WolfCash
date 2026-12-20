<?php

namespace App\Livewire\Admin\DailyClosings;

use App\Models\DailyClosing;
use App\Support\ClosingSnapshot;
use Livewire\Component;

class Show extends Component
{
    public DailyClosing $dailyClosing;

    public array $snapshot = [];

    public function mount(
        DailyClosing $dailyClosing
    ): void {
        $this->dailyClosing = $dailyClosing->load(
            'closedByUser'
        );

        // Vereins-Benutzer sehen nur ihren Verein
        $this->snapshot = ClosingSnapshot::for(
            $this->dailyClosing,
            auth()->user()
        );
    }

    public function render()
    {
        return view(
            'livewire.admin.daily-closings.show'
        )->layout('components.layouts.app');
    }
}
