<?php

/**
 * One-click setup for hosts without SSH / terminal.
 *
 *   1. If the database already has data, it does nothing and tells you so.
 *   2. Otherwise it runs `php artisan migrate --seed` and writes storage/installed.lock.
 *   3. Every later visit just shows "already installed".
 *
 * SECURITY: delete this file after the first visit. It stops working once the
 * lock file exists, and it never runs if the database already has users.
 */

$root = dirname(__DIR__);
$lock = $root . '/storage/installed.lock';

header('Content-Type: text/html; charset=UTF-8');

$render = function (string $box) {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>TrueMargin setup</title></head>'
        . '<body style="font-family:system-ui,-apple-system,\'Segoe UI\',Roboto,sans-serif;background:#F1F5F9;margin:0;padding:40px 16px">'
        . '<div style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #E2E8F0;border-radius:16px;padding:28px">'
        . '<h1 style="margin-top:0">TrueMargin setup</h1>' . $box . '</div></body></html>';
};

$okBox = '<div style="background:#F0FDF4;border:1px solid #BBF7D0;color:#166534;border-radius:12px;padding:14px">'
    . '<b>Setup complete.</b> Your database now has the tables and demo data.</div>'
    . '<p>Demo login: <b>demo@truemargin.in</b> / <b>demo123</b></p>'
    . '<p><a href="/" style="display:inline-block;background:#16A34A;color:#fff;text-decoration:none;padding:12px 18px;border-radius:12px;font-weight:700">Open dashboard</a></p>'
    . '<p style="color:#991B1B"><b>Important:</b> delete <code>public/install.php</code> from your hosting now.</p>';

if (is_file($lock)) {
    $render('<div style="background:#EFF6FF;border:1px solid #BFDBFE;color:#1E40AF;border-radius:12px;padding:14px">'
        . '<b>TrueMargin is already installed.</b></div>'
        . '<p><a href="/">Go to the dashboard</a></p>'
        . '<p style="color:#991B1B">For safety, delete <code>public/install.php</code> now.</p>');
    exit;
}

// Does the database already have users? (e.g. you imported truemargin-mysql.sql)
$hasUsers = false;
$bootstrapError = null;
try {
    require_once $root . '/vendor/autoload.php';
    $app = require_once $root . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $hasUsers = Illuminate\Support\Facades\Schema::hasTable('users')
        && Illuminate\Support\Facades\DB::table('users')->count() > 0;
} catch (Throwable $e) {
    $hasUsers = false;
    $bootstrapError = $e->getMessage();
}

if ($hasUsers) {
    file_put_contents($lock, date('c'));
    $render('<div style="background:#EFF6FF;border:1px solid #BFDBFE;color:#1E40AF;border-radius:12px;padding:14px">'
        . '<b>This database is already set up.</b> Nothing to do.</div>'
        . '<p><a href="/">Go to the dashboard</a></p>'
        . '<p style="color:#991B1B">For safety, delete <code>public/install.php</code> now.</p>');
    exit;
}

$artisan = $root . '/artisan';
if (!is_file($artisan)) {
    $render('<p style="color:#991B1B">Cannot find <code>artisan</code>. Upload the full app first, then reload this page.</p>');
    exit;
}

$out = [];
$code = 1;
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($artisan) . ' migrate --seed --force 2>&1';
exec($cmd, $out, $code);

if ($code === 0) {
    file_put_contents($lock, date('c'));
    $render($okBox);
    exit;
}

$hints = 'Fix <code>.env</code> (DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD), then reload this page. '
    . 'Alternatively, import <code>truemargin-mysql.sql</code> in phpMyAdmin.';

$render('<div style="background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;border-radius:12px;padding:14px">'
    . '<b>Setup failed.</b> ' . $hints . '</div>'
    . ($bootstrapError ? '<p style="color:#991B1B">Bootstrap error: ' . htmlspecialchars($bootstrapError) . '</p>' : '')
    . '<pre style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:12px;font-size:12px;overflow:auto;white-space:pre-wrap;">'
    . htmlspecialchars(implode("\n", $out)) . '</pre>');
