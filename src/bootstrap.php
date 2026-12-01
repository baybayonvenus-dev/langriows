<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

// Local dev reads .env. On Vercel, set the same names in Project Settings > Environment Variables.
if (is_file(ROOT . '/.env')) {
    foreach (file(ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (getenv($key) === false) putenv($key . '=' . trim($value, "\"'"));
    }
}

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
}

define('IS_LOCAL', env('APP_ENV') === 'local');

date_default_timezone_set('Asia/Manila');
error_reporting(E_ALL);
ini_set('display_errors', IS_LOCAL ? '1' : '0');

require ROOT . '/src/helpers.php';
require ROOT . '/src/db.php';
require ROOT . '/src/PgSessionHandler.php';
require ROOT . '/src/auth.php';
require ROOT . '/src/mailer.php';
require ROOT . '/src/paymongo.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
// Everything is self-hosted, so the browser may only load our own files (plus the Google map and PayMongo checkout).
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
    . "script-src 'self'; font-src 'self'; connect-src 'self'; frame-src https://www.google.com https://maps.google.com; "
    . "form-action 'self' https://checkout.paymongo.com; base-uri 'self'; frame-ancestors 'none'; object-src 'none'");

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    while (ob_get_level() > 0) ob_end_clean();
    if (IS_LOCAL) {
        http_response_code(500);
        echo '<pre>' . e((string) $e) . '</pre>';
        return;
    }
    render_error(500, 'Something went wrong', 'Please try again in a moment. If it keeps happening, contact us.');
});
