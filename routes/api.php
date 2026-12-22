<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CompetitorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DigestController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\SuperadminController;
use App\Support\TrueMargin;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'TrueMargin Quick Commerce SaaS',
        'platforms' => TrueMargin::PLATFORMS,
        'db' => config('database.default'),
    ]);
});

Route::post('/auth/signup', [AuthController::class, 'signup']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/demo', [AuthController::class, 'demo']);
Route::post('/auth/logout', [AuthController::class, 'logout']);
Route::middleware('token:optional')->get('/auth/me', [AuthController::class, 'me']);

Route::middleware('token')->group(function () {
    Route::get('/overview', [DashboardController::class, 'overview']);
    Route::get('/products', [DashboardController::class, 'products']);
    Route::get('/stores', [DashboardController::class, 'stores']);
    Route::get('/inventory', [DashboardController::class, 'inventory']);
    Route::get('/payouts', [DashboardController::class, 'payouts']);
    Route::get('/alerts', [DashboardController::class, 'alerts']);
    Route::post('/alerts/{id}/resolve', [DashboardController::class, 'resolve']);
    Route::post('/alerts/{id}/ack', [DashboardController::class, 'ack']);
    Route::get('/digest', [DashboardController::class, 'digest']);
    Route::get('/channels', [DashboardController::class, 'channels']);
    Route::post('/simulate', [DashboardController::class, 'simulate']);

    Route::get('/imports/template', [ImportController::class, 'template']);
    Route::post('/imports', [ImportController::class, 'upload']);
    Route::post('/imports/{jobId}/commit', [ImportController::class, 'commit']);

    Route::get('/competitors', [CompetitorController::class, 'index']);
    Route::get('/competitors/categories', [CompetitorController::class, 'categories']);
    Route::post('/competitors/watches', [CompetitorController::class, 'store']);
    Route::get('/competitors/watches/{id}', [CompetitorController::class, 'show']);
    Route::post('/competitors/watches/{id}/check', [CompetitorController::class, 'check']);
    Route::post('/competitors/watches/{id}/remove', [CompetitorController::class, 'remove']);
    Route::post('/competitors/products/{id}/role', [CompetitorController::class, 'role']);

    Route::get('/billing/plans', [BillingController::class, 'plans']);
    Route::get('/billing/status', [BillingController::class, 'status']);
    Route::post('/billing/checkout', [BillingController::class, 'checkout']);
    Route::post('/billing/verify', [BillingController::class, 'verify']);

    Route::get('/digest/settings', [DigestController::class, 'settings']);
    Route::post('/digest/settings', [DigestController::class, 'saveSettings']);
    Route::post('/digest/send', [DigestController::class, 'send']);
    Route::get('/digest/logs', [DigestController::class, 'logs']);
});

// ---- Superadmin: manage every brand, log in as a brand ----
Route::post('/admin/login', [SuperadminController::class, 'login']);

Route::middleware('admin')->group(function () {
    Route::get('/admin/stats', [SuperadminController::class, 'stats']);
    Route::get('/admin/brands', [SuperadminController::class, 'brands']);
    Route::get('/admin/brand/{id}', [SuperadminController::class, 'brand']);
    Route::post('/admin/brand/{id}/impersonate', [SuperadminController::class, 'impersonate']);
    Route::post('/admin/brand/{id}/plan', [SuperadminController::class, 'setPlan']);
    Route::post('/admin/brand/{id}/credits', [SuperadminController::class, 'adjustCredits']);
    Route::post('/admin/brand/{id}/status', [SuperadminController::class, 'setStatus']);
});

// Called while impersonating a brand, so the bearer token belongs to the
// brand - the admin's own token travels in X-Admin-Token instead.
Route::post('/admin/leave', [SuperadminController::class, 'leave']);
