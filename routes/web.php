<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response(file_get_contents(public_path('site/index.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);
});

// Keep the existing dashboard SPA available without making it the default.
Route::get('/dashboard', function () {
    return response(file_get_contents(public_path('spa/index.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);
});

// Separate public website. The dashboard SPA and its catch-all remain intact.
Route::get('/register', function () {
    return response(file_get_contents(public_path('site/register.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);
});

Route::prefix('site')->group(function () {
    $html = fn (string $file) => response(file_get_contents(public_path('site/'.$file)), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-store',
    ]);

    Route::get('/', fn () => $html('index.html'));
    Route::get('/admin', fn () => $html('admin.html'));
    Route::get('/account', fn () => $html('account.html'));
    Route::get('/register', fn () => $html('register.html'));
    Route::get('/{page}', function (string $page) use ($html) {
        abort_unless(in_array($page, ['use-cases', 'products', 'pricing', 'contact'], true), 404);

        return $html('index.html');
    })->where(['page' => '[a-z-]+']);
});

// Remaining non-API paths retain the dashboard fallback.
// Unknown /api/* paths must never get the dashboard HTML.
Route::get('/{path?}', function ($path = null) {
    if ($path && (str_starts_with($path, 'api/') || $path === 'api')) {
        return response()->json(['error' => 'Not found'], 404);
    }

    $file = public_path('spa/'.$path);
    if ($path && ! str_contains($path, '..') && is_file($file)) {
        return response()->file($file);
    }

    return response()->file(public_path('spa/index.html'), ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('path', '.*');
