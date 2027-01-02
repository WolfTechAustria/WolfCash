<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\SettingsWriter;
use App\Services\SetupProgress;

/**
 * Überschrift und Vortext des Zahlungsbelegs. Bearbeitet wird der Kopf,
 * der wirklich gedruckt wird: der eigene des Vereins oder der aus den
 * Einstellungen.
 */
class ReceiptHeader extends Step
{
    public string $title = '';

    public string $intro = '';

    protected function key(): string
    {
        return SetupProgress::RECEIPT;
    }

    private function club(): ?Club
    {
        return app(SetupProgress::class)->receiptClub(auth()->user());
    }

    public function mount(): void
    {
        $club = $this->club();

        $this->title = $club ? (string) $club->receipt_title : Setting::receiptTitle();
        $this->intro = $club ? (string) $club->receipt_intro : Setting::receiptIntro();
    }

    protected function persist(): void
    {
        $club = $this->club();

        $this->validate([
            'title' => ['nullable', 'string', 'max:'.($club ? 255 : 32)],
            'intro' => ['nullable', 'string', 'max:'.($club ? 1000 : 300)],
        ], attributes: ['title' => 'Überschrift', 'intro' => 'Vortext']);

        if (! $club) {
            app(SettingsWriter::class)->save([
                Setting::RECEIPT_TITLE => trim($this->title),
                Setting::RECEIPT_INTRO => trim($this->intro),
            ]);

            return;
        }

        $club->fill([
            'receipt_title' => trim($this->title) ?: null,
            'receipt_intro' => trim($this->intro) ?: null,
        ]);

        if ($club->isDirty()) {
            $club->save();

            app(ActivityLogger::class)->log(ActivityLog::SETTINGS_UPDATED, "Verein „{$club->name}“ bearbeitet", $club);
        }
    }

    public function render()
    {
        $club = $this->club();

        return view('livewire.admin.setup.steps.receipt-header', [
            'club' => $club,
            'isAdmin' => auth()->user()->isAdmin(),
            // eigener Belegkopf: für diese Vereine gilt der hier nicht
            'ownHeaders' => $club ? collect() : Club::ordered()
                ->filter(fn (Club $one) => filled($one->receipt_title) || filled($one->receipt_intro)),
            'isMulti' => Club::isMulti(),
        ]);
    }
}
