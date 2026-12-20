<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Support\StartLogo;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Admin → Einstellungen → Logo: Vereinslogo für die Startseite.
 */
class StartLogoForm extends Component
{
    use AdminOnly;
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $logo = null;

    public function upload(ActivityLogger $logger): void
    {
        $this->validate([
            'logo' => ['required', 'image', 'mimes:'.implode(',', StartLogo::MIMES), 'max:'.StartLogo::MAX_KB],
        ], [
            'logo.required' => 'Bitte zuerst eine Bilddatei auswählen.',
            'logo.image' => 'Bitte ein Bild als PNG, JPG oder WebP hochladen.',
            'logo.mimes' => 'Bitte ein Bild als PNG, JPG oder WebP hochladen.',
            'logo.max' => 'Das Logo darf höchstens 2 MB groß sein.',
        ]);

        StartLogo::store($this->logo);

        $logger->log(ActivityLog::SETTINGS_UPDATED, 'Logo der Startseite hochgeladen');

        $this->reset('logo');
        session()->flash('logoSaved', 'Das Logo wurde gespeichert und erscheint auf der Startseite.');
    }

    public function remove(ActivityLogger $logger): void
    {
        StartLogo::remove();

        $logger->log(ActivityLog::SETTINGS_UPDATED, 'Logo der Startseite entfernt');

        session()->flash('logoSaved', 'Das Logo wurde entfernt.');
    }

    public function render()
    {
        return view('livewire.admin.settings.start-logo-form', [
            'logoUrl' => StartLogo::url(),
        ]);
    }
}
