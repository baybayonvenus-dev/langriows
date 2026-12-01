<?php
declare(strict_types=1);

/** Calls the Supabase Auth REST API. Returns [httpStatus, decodedJson]; status 0 = could not reach it. */
function supabase_auth(string $path, array $body, string $method = 'POST', ?string $accessToken = null, ?string $apiKey = null): array
{
    $base = env('SUPABASE_URL') ?? throw new RuntimeException('SUPABASE_URL is not set');
    $key = $apiKey ?? env('SUPABASE_ANON_KEY') ?? throw new RuntimeException('SUPABASE_ANON_KEY is not set');

    $headers = ['apikey: ' . $key, 'Content-Type: application/json'];
    if ($accessToken) $headers[] = 'Authorization: Bearer ' . $accessToken;
    $ch = curl_init(rtrim($base, '/') . '/auth/v1/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_THROW_ON_ERROR),
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        error_log('Supabase Auth unreachable: ' . curl_error($ch));
        return [0, []];
    }
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode((string) $raw, true) ?: []];
}

/**
 * Admin Auth API call with the server-only service role (secret) key. Used to make sign-up codes and
 * reset links without Supabase emailing them, so our own mailer sends them and Supabase's email limit never applies.
 */
function supabase_admin(string $path, array $body): array
{
    $key = env('SUPABASE_SERVICE_ROLE_KEY');
    if (!$key) {
        error_log('SUPABASE_SERVICE_ROLE_KEY is not set');
        return [0, []];
    }
    // Legacy keys are JWTs and go in Authorization too; new sb_secret_ keys go only in apikey.
    return supabase_auth($path, $body, 'POST', str_starts_with($key, 'eyJ') ? $key : null, $key);
}

const AUTH_DOWN = 'We cannot reach the login service right now. Please try again in a minute.';
const EMAIL_UNCONFIRMED = 'Please confirm your email first. Enter the 6-digit code we sent you.';

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!session_ok(false) || empty($_SESSION['uid'])) return null;
    try {
        $user = q('select p.id, p.full_name, p.mobile, p.address, p.emergency_name, p.emergency_mobile,
                          p.role::text as role, p.created_at, u.email
                   from app.profiles p join auth.users u on u.id = p.id
                   where p.id = ? and p.is_active', [$_SESSION['uid']])->fetch() ?: null;
        if (!$user) unset($_SESSION['uid']);  // deleted or deactivated: log out
    } catch (Throwable $e) {
        error_log('current_user failed: ' . $e->getMessage());
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please log in first.');
        redirect('/login?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
    return $user;
}

/** Staff and admin pages. $roles narrows it further (e.g. ['admin']). */
function require_staff(array $roles = ['staff', 'admin']): array
{
    $user = current_user();
    if (!$user) {
        redirect('/admin/login?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/admin'));
    }
    if (!in_array($user['role'], $roles, true)) {
        if (!in_array($user['role'], ['staff', 'admin'], true)) redirect('/me');
        flash('error', 'Only admins can open that page.');
        redirect('/admin');
    }
    return $user;
}

function is_admin(?array $user): bool
{
    return ($user['role'] ?? '') === 'admin';
}

function log_in(string $userId): void
{
    session_ok();
    session_regenerate_id(true);
    $_SESSION = ['uid' => $userId];  // fresh session: new CSRF token too
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = array_map(fn($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2));
    return mb_strtoupper(implode('', $letters)) ?: '?';
}

/** Checks email + password with Supabase. Returns [userId|null, errorMessage|null, accessToken|null]. */
function check_password(string $email, string $password): array
{
    if (login_throttled($email)) return [null, 'Too many tries. Wait 15 minutes, then try again.', null];
    [$status, $res] = supabase_auth('token?grant_type=password', ['email' => $email, 'password' => $password]);
    if ($status === 0) return [null, AUTH_DOWN, null];
    if ($status !== 200 || empty($res['user']['id'])) {
        record_login_attempt($email, false);
        return [null, match (true) {
            $status === 429 => 'Too many tries. Wait a few minutes, then try again.',
            ($res['error_code'] ?? '') === 'email_not_confirmed' => EMAIL_UNCONFIRMED,
            default => 'Wrong email or password.',
        }, null];
    }
    record_login_attempt($email, true);
    return [$res['user']['id'], null, $res['access_token'] ?? null];
}

// ---------------------------------------------------------------- login throttle

function login_throttled(string $email): bool
{
    $row = q("select count(*) filter (where email = ?) as by_email, count(*) filter (where ip = ?) as by_ip
              from app.auth_attempts
              where not succeeded and created_at > now() - interval '15 minutes' and (email = ? or ip = ?)",
        [$email, client_ip(), $email, client_ip()])->fetch();
    return $row['by_email'] >= 5 || $row['by_ip'] >= 20;
}

function record_login_attempt(string $email, bool $succeeded): void
{
    q('insert into app.auth_attempts (ip, email, succeeded) values (?, ?, ?)', [client_ip(), $email, $succeeded ? 't' : 'f']);
}

// ---------------------------------------------------------------- email send throttle
// shortcut: sent emails are logged in auth_attempts as succeeded rows with a "mail:" prefix, so no migration is needed
// and the login throttle (failed rows only) ignores them; give them their own table if they ever need more columns.

/** One email per address per minute, 5 per address and 20 per IP per hour. Stops anyone using the form to spam. */
function mail_throttled(string $email): bool
{
    $key = 'mail:' . $email;
    $row = q("select count(*) filter (where email = ?) as by_email,
                     count(*) filter (where email = ? and created_at > now() - interval '1 minute') as last_minute,
                     count(*) filter (where ip = ?) as by_ip
              from app.auth_attempts
              where succeeded and email like 'mail:%' and created_at > now() - interval '1 hour' and (email = ? or ip = ?)",
        [$key, $key, client_ip(), $key, client_ip()])->fetch();
    return $row['last_minute'] > 0 || $row['by_email'] >= 5 || $row['by_ip'] >= 20;
}

function record_mail_sent(string $email): void
{
    q('insert into app.auth_attempts (ip, email, succeeded) values (?, ?, ?)', [client_ip(), 'mail:' . $email, 't']);
}
