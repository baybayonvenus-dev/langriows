<?php
declare(strict_types=1);

// Exercise the real verification handler without network requests, sessions, or email.
function input(string $key, string $default = ''): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : $default;
}

function session_ok(bool $create = true): bool { return true; }
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function icon(string $name, string $class = ''): string { return ''; }
function csrf_field(): string { return ''; }

function view(string $name, array $data = [], string $layout = 'public', int $status = 200): void
{
    $GLOBALS['verification_view'] = ['name' => $name, 'data' => $data, 'status' => $status];
}

function supabase_auth(string $path, array $body, string $method = 'POST', ?string $accessToken = null, ?string $apiKey = null): array
{
    $GLOBALS['verification_request'] = ['path' => $path, 'body' => $body];
    return [403, ['error_code' => 'otp_expired', 'msg' => 'Token has expired or is invalid']];
}

require dirname(__DIR__, 2) . '/src/handlers/auth.php';

$failures = 0;
function check(bool $condition, string $description): void
{
    global $failures;
    echo ($condition ? 'ok - ' : 'FAIL - ') . $description . PHP_EOL;
    if (!$condition) $failures++;
}

foreach (['012345', '01234567', '0123456789'] as $token) {
    $_SESSION = ['verify_email' => 'verification-test@example.invalid'];
    $_POST = ['code' => $token];
    unset($GLOBALS['verification_request'], $GLOBALS['verification_view']);
    verify_submit();
    check(($GLOBALS['verification_request']['body']['token'] ?? null) === $token,
        strlen($token) . '-digit codes reach Supabase intact, including leading zeros');
}

foreach (['12345', '12345678901', ''] as $token) {
    $_SESSION = ['verify_email' => 'verification-test@example.invalid'];
    $_POST = ['code' => $token];
    unset($GLOBALS['verification_request'], $GLOBALS['verification_view']);
    verify_submit();
    check(!isset($GLOBALS['verification_request']) && ($GLOBALS['verification_view']['status'] ?? null) === 422,
        'Reject a ' . strlen($token) . '-digit code before contacting Supabase');
}

$email = 'verification-test@example.invalid';
$error = '';
ob_start();
require dirname(__DIR__, 2) . '/views/auth/verify.php';
$html = (string) ob_get_clean();
preg_match('/pattern="([^"]+)"/', $html, $pattern);
check(isset($pattern[1]) && preg_match('~\A(?:' . $pattern[1] . ')\z~', '01234567') === 1,
    'The rendered browser form accepts the complete eight-digit email code');
check(!str_contains($html, '6-digit'), 'The page does not incorrectly promise a six-digit code');

exit($failures ? 1 : 0);
