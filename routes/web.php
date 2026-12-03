<?php

use Illuminate\Support\Facades\Route;

/**
 * React SPA Catch-All Fallback Route
 * 
 * Serves the React production build (public/index.html) for all web routes
 * (e.g., /, /shop, /catalog, /cart, /checkout, /admin/*) while letting
 * /api/* and /storage/* pass through untouched.
 */
Route::get('/{any?}', function () {
    $indexPath = public_path('index.html');
    if (file_exists($indexPath)) {
        return response()->file($indexPath);
    }
    return view('welcome');
})->where('any', '^(?!api|storage|docs).*$');

/**
 * Public storage media server fallback.
 *
 * Ensures all files stored in storage/app/public/ (media/products, media/categories,
 * media/heroes, etc.) are always publicly accessible over HTTP/HTTPS with proper CORS
 * and long-life caching, even on systems where symlinks are restricted or fail on Windows.
 */
Route::options('/storage/{path}', function (\Illuminate\Http\Request $request) {
    $allowedOrigins = config('cors.allowed_origins', ['*']);
    $origin = in_array('*', $allowedOrigins, true)
        ? '*'
        : (app(\Fruitcake\Cors\CorsService::class)->isOriginAllowed($request)
            ? (string) $request->header('Origin')
            : ($allowedOrigins[0] ?? config('app.url')));

    return response('', 204, [
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS',
        'Access-Control-Allow-Headers' => '*',
    ]);
})->where('path', '.*');

Route::get('/storage/{path}', function (\Illuminate\Http\Request $request, string $path) {
    $filePath = storage_path('app/public/' . $path);

    // Prevent directory traversal attacks
    $basePath = realpath(storage_path('app/public'));
    $resolved = realpath($filePath);

    if (!$resolved || !$basePath || !str_starts_with($resolved, $basePath) || !is_file($resolved)) {
        abort(404, 'Image not found.');
    }

    $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
    $mimeType = match ($ext) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'avif' => 'image/avif',
        default => 'application/octet-stream',
    };

    $allowedOrigins = config('cors.allowed_origins', ['*']);
    $origin = in_array('*', $allowedOrigins, true)
        ? '*'
        : (app(\Fruitcake\Cors\CorsService::class)->isOriginAllowed($request)
            ? (string) $request->header('Origin')
            : ($allowedOrigins[0] ?? config('app.url')));

    $headers = [
        'Content-Type' => $mimeType,
        'Content-Length' => filesize($resolved),
        'Cache-Control' => 'public, max-age=31536000, immutable',
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS',
        'X-Content-Type-Options' => 'nosniff',
    ];

    if ($mimeType === 'application/octet-stream') {
        $headers['Content-Disposition'] = 'attachment';
    }

    return response()->stream(function () use ($resolved) {
        $stream = fopen($resolved, 'rb');
        fpassthru($stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
    }, 200, $headers);
})->where('path', '.*')->name('storage.media');
