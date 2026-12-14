<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UserManual;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManualImageController extends Controller
{
    /**
     * Liefert einen Screenshot der Anleitung aus.
     */
    public function __invoke(UserManual $manual, string $image): BinaryFileResponse
    {
        $path = $manual->imagePath($image);

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
