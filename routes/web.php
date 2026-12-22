<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->file(public_path('spa/index.html'), [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);
});

// Any non-API path also serves the dashboard (single-page app).
// Unknown /api/* paths must never get the dashboard HTML.
Route::get('/{path?}', function ($path = null) {
    if ($path && (str_starts_with($path, 'api/') || $path === 'api')) {
        return response()->json(['error' => 'Not found'], 404);
    }

    $file = public_path('spa/' . $path);
    if ($path && ! str_contains($path, '..') && is_file($file)) {
        return response()->file($file);
    }

    return response()->file(public_path('spa/index.html'), ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('path', '.*');
