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
    use WithFileUploads {
        _uploadErrored as livewireUploadErrored;
    }

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $logo = null;

    /**
     * Übertragung zum Server gescheitert (Livewire meldet nur „failed
     * to upload“): verständliche Meldung mit Hinweis.
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple)
    {
        if ($errorsInJson !== null) {
            $this->livewireUploadErrored($name, $errorsInJson, $isMultiple);
        }

        $this->dispatch('upload:errored', name: $name)->self();

        throw \Illuminate\Validation\ValidationException::withMessages([
            $name => 'Das Bild konnte nicht zum Server übertragen werden. Bitte erneut versuchen; bei einer großen Datei das Bild vorher verkleinern (z. B. unter 1 MB).',
        ]);
    }

    public function saveLogo(ActivityLogger $logger): void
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

    public function removeLogo(ActivityLogger $logger): void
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
