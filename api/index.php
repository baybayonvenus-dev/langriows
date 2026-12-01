<?php
declare(strict_types=1);

// The only PHP entry point. Vercel sends every non-static request here (vercel.json).
// Local dev:  php -S localhost:8000 -t public api/index.php
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . '/../public' . (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/'));
    if ($file && is_file($file) && str_starts_with($file, realpath(__DIR__ . '/../public'))) {
        return false;  // let the built-in server send the static file
    }
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/routes.php';
