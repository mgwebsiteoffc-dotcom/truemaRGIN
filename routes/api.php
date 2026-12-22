<?php

use App\Http\Controllers\ApiAdminController;
use App\Http\Controllers\ApiBillingController;
use App\Http\Controllers\ApiIntegrationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CompetitorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DigestController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\SiteContentController;
use App\Http\Controllers\SiteController;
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

// Public /site website data and contact form (no dashboard session required).
Route::get('/site/plans', [SiteController::class, 'index']);
Route::get('/site/content', [SiteContentController::class, 'show']);
Route::post('/site/contact', [SiteController::class, 'contact'])->middleware('throttle:5,1');
Route::get('/site/platforms', [SiteController::class, 'platforms'])->middleware('throttle:30,1');
Route::post('/webhooks/razorpay', [RazorpayWebhookController::class, 'handle'])->middleware('throttle:120,1');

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

    // API packs/subscriptions are separate from dashboard billing records.
    Route::get('/api-billing', [ApiBillingController::class, 'index']);
    Route::post('/api-billing/checkout', [ApiBillingController::class, 'checkout']);
    Route::post('/api-billing/verify', [ApiBillingController::class, 'verify']);

    // Submitted links are resolved by QuickCommerceAPI, never fetched by TrueMargin.
    Route::post('/integration/resolve', [ApiIntegrationController::class, 'resolve']);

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

    // Persistent public website copy, editable only by the top-level admin role.
    Route::get('/admin/content', [SiteContentController::class, 'index']);
    Route::put('/admin/content', [SiteContentController::class, 'update']);
    Route::post('/admin/content/{key}/reset', [SiteContentController::class, 'reset']);

    // QuickCommerceAPI provider and customer API-plan management.
    Route::get('/admin/api', [ApiAdminController::class, 'index']);
    Route::put('/admin/api/settings', [ApiAdminController::class, 'updateSettings']);
    Route::post('/admin/api/plans', [ApiAdminController::class, 'storePlan']);
    Route::put('/admin/api/plans/{id}', [ApiAdminController::class, 'updatePlan']);
    Route::delete('/admin/api/plans/{id}', [ApiAdminController::class, 'destroyPlan']);
    Route::get('/admin/api/messages', [ApiAdminController::class, 'messages']);
    Route::put('/admin/api/messages/{id}', [ApiAdminController::class, 'updateMessage']);
    Route::get('/admin/api/purchases', [ApiAdminController::class, 'purchases']);
    Route::put('/admin/api/purchases/{id}/fulfill', [ApiAdminController::class, 'fulfill']);
    Route::get('/admin/api/subscriptions', [ApiAdminController::class, 'subscriptions']);
    Route::put('/admin/api/subscriptions/{id}', [ApiAdminController::class, 'updateSubscription']);
    Route::get('/admin/api/provider-credits', [ApiAdminController::class, 'providerCredits']);
    Route::get('/admin/api/provider-platforms', [ApiAdminController::class, 'providerPlatforms']);
});

// Called while impersonating a brand, so the bearer token belongs to the
// brand - the admin's own token travels in X-Admin-Token instead.
Route::post('/admin/leave', [SuperadminController::class, 'leave']);
