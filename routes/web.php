<?php

use App\Http\Controllers\FrontendController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FrontendController::class, 'home'])->name('home');

Route::get('/access-denied', function () {
    return response()->json(['message' => 'Access Denied'], 403);
})->name('access.denied');

// Placeholder image served at a requested size (e.g. /default-image/150x50)
Route::get('/default-image/{size}', function (string $size) {
    $source = public_path('assets/images/default/default.jpg');

    if (!preg_match('/^(\d{1,4})x(\d{1,4})$/', $size, $m) || !is_file($source)) {
        abort(404);
    }

    [$width, $height] = [(int) $m[1], (int) $m[2]];

    try {
        if (!function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('GD not available');
        }

        $src = imagecreatefromjpeg($source);
        $dst = imagecreatetruecolor($width, $height);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 240, 240, 245));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, imagesx($src), imagesy($src));

        ob_start();
        imagejpeg($dst, null, 90);
        $binary = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return response($binary, 200, [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    } catch (\Throwable $e) {
        return response()->file($source, ['Content-Type' => 'image/jpeg']);
    }
})->name('default.image');

/*
|--------------------------------------------------------------------------
| PWA (Progressive Web App)
|--------------------------------------------------------------------------
| Manifest + offline fallback for the installable mobile app shell.
*/
Route::get('/pwa/manifest.json', [\App\Http\Controllers\PwaController::class, 'manifest'])
    ->name('pwa.manifest');

Route::get('/pwa/offline', [\App\Http\Controllers\PwaController::class, 'offline'])
    ->name('pwa.offline');

Route::get('/datadeletion', [FrontendController::class, 'dataDeletion'])->name('datadeletion');

Route::get('/privacy-policy', [FrontendController::class, 'privacyPolicy'])->name('privacy.policy');
Route::get('/terms-of-service', [FrontendController::class, 'termsOfService'])->name('terms.of.service');
