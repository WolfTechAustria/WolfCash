<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Logo des Vereins auf der Startseite (Auswahl Administration /
 * Bonieren). Hochgeladen unter Admin → Einstellungen → Logo, liegt
 * im privaten Speicher und wird über /logo ausgeliefert.
 */
class StartLogo
{
    public const SETTING = 'start_logo';

    public const DIRECTORY = 'branding';

    /** Erlaubte Formate (kein SVG: könnte Skripte enthalten). */
    public const MIMES = ['png', 'jpg', 'jpeg', 'webp'];

    public const MAX_KB = 2048;

    public static function path(): ?string
    {
        try {
            $path = (string) Setting::valueOf(self::SETTING, '');
        } catch (\Throwable) {
            // Startseite muss auch ohne Datenbank erscheinen (Weg zur Kasse)
            return null;
        }

        return $path !== '' && Storage::disk('local')->exists($path) ? $path : null;
    }

    public static function exists(): bool
    {
        return self::path() !== null;
    }

    /**
     * Adresse mit Versionsnummer, damit ein neues Logo sofort erscheint.
     */
    public static function url(): ?string
    {
        $path = self::path();

        return $path ? route('start-logo', ['v' => Storage::disk('local')->lastModified($path)]) : null;
    }

    public static function store(UploadedFile $file): string
    {
        self::deleteFiles();

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        $path = $file->storeAs(self::DIRECTORY, 'logo.'.$extension, 'local');

        Setting::putValue(self::SETTING, $path);

        return $path;
    }

    public static function remove(): void
    {
        self::deleteFiles();

        Setting::query()->where('key', self::SETTING)->delete();
        \Illuminate\Support\Facades\Cache::forget('setting:'.self::SETTING);
    }

    public static function deleteFiles(): void
    {
        Storage::disk('local')->deleteDirectory(self::DIRECTORY);
    }
}
