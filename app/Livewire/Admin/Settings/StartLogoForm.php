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
        _finishUpload as livewireFinishUpload;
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

    /**
     * Datei fertig übertragen: Fehler dabei (z. B. fehlende Schreibrechte
     * im Speicherordner) als Meldung zeigen statt als Fehler 500.
     */
    public function _finishUpload($name, $tmpPath, $isMultiple, $append = true)
    {
        try {
            $this->livewireFinishUpload($name, $tmpPath, $isMultiple, $append);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->logo = null;
            $this->addError('logo', 'Das Bild konnte nicht übernommen werden: '.$e->getMessage());
        }
    }

    /**
     * Vorschau des gewählten Bilds; ohne Vorschau, wenn Livewire das
     * Format nicht anzeigen kann (sonst Fehler 500 beim Anzeigen).
     */
    public function previewUrl(): ?string
    {
        if (! $this->logo instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
            return null;
        }

        try {
            return $this->logo->temporaryUrl();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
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

        try {
            StartLogo::store($this->logo);
        } catch (\Throwable $e) {
            report($e);
            $this->addError('logo', 'Das Logo konnte nicht gespeichert werden: '.$e->getMessage());

            return;
        }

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
