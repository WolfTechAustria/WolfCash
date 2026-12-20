<?php

namespace App\Http\Controllers;

use App\Support\StartLogo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Liefert das Vereinslogo der Startseite aus (öffentlich, wie die
 * Startseite selbst).
 */
class StartLogoController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $path = StartLogo::path();

        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
