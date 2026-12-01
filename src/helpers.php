<?php
declare(strict_types=1);

const ASSET_V = '13';  // bump after changing CSS, JS or photos (static files are cached for a year)

// SAMPLE contact details: replace with the operator's real ones.
const CONTACT = [
    'phone'   => '0917 000 0000',
    'email'   => 'hello@sakaycaluya.ph',
    'office'  => 'Caluya Port Terminal, Caluya, Antique',
    'hours'   => 'Daily, 5:00 AM - 6:00 PM',
];

const AMENITIES = [  // code => [icon, label]
    'aircon'     => ['snow', 'Air-con'],
    'restroom'   => ['badge-wc', 'Restroom'],
    'luggage'    => ['suitcase', 'Luggage'],
    'life_vests' => ['life-preserver', 'Life vests'],
    'tv'         => ['tv', 'TV'],
    'snacks'     => ['cup-hot', 'Snacks'],
    'open_deck'  => ['wind', 'Open deck'],
    'charging'   => ['plug', 'Charging'],
];

const BOAT_TYPES = ['fastcraft' => 'Fastcraft', 'motorbanca' => 'Motorbanca', 'roro' => 'RoRo'];

/** A message that is safe to show the user (thrown inside handlers, caught into a toast). */
final class UserError extends RuntimeException {}

// ---------------------------------------------------------------- output

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, string $class = ''): string
{
    return '<i class="bi bi-' . e($name) . ($class ? ' ' . e($class) : '') . '" aria-hidden="true"></i>';
}

function asset(string $path): string
{
    return '/' . ltrim($path, '/') . '?v=' . ASSET_V;
}

function img_url(string $file): string
{
    if (str_starts_with($file, 'https://')) return $file;  // uploaded photo in Supabase Storage
    return '/img/' . rawurlencode($file) . '?v=' . ASSET_V;
}

function pill(string $tone, string $label, ?string $iconName = null): string
{
    return '<span class="pill pill-' . e($tone) . ($iconName ? ' has-icon' : '') . '">'
        . ($iconName ? icon($iconName) : '') . e($label) . '</span>';
}

/** Booking progress: pick a trip, add passengers, get the QR ticket. */
function booking_steps(int $at): string
{
    $out = '';
    foreach (['Pick trip', 'Passengers', 'QR ticket'] as $i => $label) {
        $n = $i + 1;
        $out .= '<li class="' . ($n < $at ? 'done' : ($n === $at ? 'active' : '')) . '"' . ($n === $at ? ' aria-current="step"' : '') . '>'
            . '<span>' . ($n < $at ? icon('check-lg') : $n) . '</span>' . $label . '</li>';
    }
    return '<ol class="steps" aria-label="Booking steps">' . $out . '</ol>';
}

function amenity_icons(array|string|null $codes, bool $labels = false): string
{
    if (is_string($codes)) $codes = $codes === '{}' ? [] : explode(',', trim($codes, '{}'));  // Postgres text[] literal
    $out = '';
    foreach ($codes ?? [] as $c) {
        if (!isset(AMENITIES[$c])) continue;
        [$ic, $label] = AMENITIES[$c];
        $out .= '<span class="amenity" title="' . e($label) . '">' . icon($ic) . '<span class="' . ($labels ? 'amenity-label' : 'visually-hidden') . '">' . e($label) . '</span>' . '</span>';
    }
    return $out ? '<div class="amenities">' . $out . '</div>' : '';
}

function money(int|string|null $centavos): string
{
    return '₱' . number_format(((int) $centavos) / 100, 2);
}

/** Formats a Postgres timestamptz in Manila time. */
function ph_time(string $ts, string $format = 'M j, Y g:i A'): string
{
    return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Manila'))->format($format);
}

function iso(string $ts): string
{
    return (new DateTimeImmutable($ts))->format(DATE_ATOM);
}

/** "in 45 min", "in 5 hours", "in 2 days" */
function time_until(string $ts): string
{
    $s = strtotime($ts) - time();
    return match (true) {
        $s < 3600 => 'in ' . max(1, intdiv($s, 60)) . ' min',
        $s < 86400 => 'in ' . intdiv($s, 3600) . (intdiv($s, 3600) === 1 ? ' hour' : ' hours'),
        default => 'in ' . intdiv($s, 86400) . (intdiv($s, 86400) === 1 ? ' day' : ' days'),
    };
}

/** "5 min ago", "3 h ago", or the date */
function time_ago(string $ts): string
{
    $s = time() - strtotime($ts);
    return match (true) {
        $s < 60 => 'just now',
        $s < 3600 => intdiv($s, 60) . ' min ago',
        $s < 86400 => intdiv($s, 3600) . ' h ago',
        default => ph_time($ts, 'M j'),
    };
}

function duration(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return trim(($h ? "{$h}h " : '') . ($m ? "{$m}m" : ''));
}

function slug(string $text): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
}

function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function invalid(array $errors, string $key): string
{
    return isset($errors[$key]) ? ' is-invalid' : '';
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . icon('exclamation-circle') . ' ' . e($errors[$key]) . '</div>' : '';
}

/**
 * SakayCaluya mark: a map pin (the place, Caluya) holding a ferry on the waves (sakay, the ride),
 * with the island sun. Pin takes currentColor; boat and waves take --logo-ink (white by default).
 * Standalone copy: public/img/logo.svg. $size is the height.
 */
function logo_svg(int $size = 40): string
{
    $w = (int) round($size * 48 / 56);
    return <<<SVG
    <svg class="logo" viewBox="0 0 48 56" width="{$w}" height="{$size}" aria-hidden="true">
      <path class="lg-pin" d="M24 55S3 35.6 3 22.5a21 21 0 0 1 42 0C45 35.6 24 55 24 55z"/>
      <circle class="lg-sun" cx="33.5" cy="11.5" r="3.2"/>
      <rect class="lg-ink" x="23" y="13.5" width="1.6" height="5" rx=".8"/>
      <path class="lg-ink" d="M19 22.2v-4.2h9.6v4.2z"/>
      <path class="lg-ink" d="M14.4 27.2v-5.4h16.4l3.8 5.4z"/>
      <path class="lg-ink" d="M10.5 27h27l-4.2 6.2H14.7z"/>
      <rect class="lg-pin" x="17.3" y="23.4" width="3" height="2.1" rx=".5"/>
      <rect class="lg-pin" x="22.1" y="23.4" width="3" height="2.1" rx=".5"/>
      <rect class="lg-pin" x="26.9" y="23.4" width="3" height="2.1" rx=".5"/>
      <path class="lg-wave" d="M12 38.5c2 0 2-1.5 4-1.5s2 1.5 4 1.5 2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5 2 1.5 4 1.5" stroke-width="2.2"/>
      <path class="lg-wave" d="M17 43.6c1.75 0 1.75-1.2 3.5-1.2s1.75 1.2 3.5 1.2 1.75-1.2 3.5-1.2 1.75 1.2 3.5 1.2" stroke-width="2" opacity=".7"/>
    </svg>
    SVG;
}

/** Fixed-ratio photo slot. Empty or missing file shows the boat mark (file names: docs/photos.md). */
function photo(?string $file, string $alt, int $w, int $h, string $class = '', bool $eager = false): string
{
    $img = $file
        ? '<img src="' . e(img_url($file)) . '" alt="' . e($alt) . '" width="' . $w . '" height="' . $h . '" '
          . ($eager ? 'fetchpriority="high"' : 'loading="lazy"') . ' decoding="async" data-fallback>'
        : '';
    return '<div class="photo ' . e($class) . '" style="aspect-ratio:' . $w . '/' . $h . '">'
        . '<span class="photo-fallback">' . logo_svg(96) . '</span>' . $img . '</div>';
}

/** Full-bleed header photo with a phone-size version. $name has -768 variant in public/img. */
function hero_img(string $name): string
{
    return '<img class="hero-img" src="' . img_url("$name.webp") . '" srcset="' . img_url("$name-768.webp") . ' 768w, '
        . img_url("$name.webp") . ' 1400w" sizes="100vw" width="1400" height="768" alt="" fetchpriority="high" decoding="async">';
}

function section_head(string $iconName, string $eyebrow, string $title, string $text = '', bool $center = true): string
{
    return '<div class="section-head' . ($center ? '' : ' text-start') . '">'
        . '<span class="eyebrow">' . icon($iconName) . e($eyebrow) . '</span>'
        . '<h2>' . e($title) . '</h2>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '')
        . '</div>';
}

function wave(): string
{
    return '<svg class="wave" viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true">'
        . '<path fill="currentColor" d="M0 40C240 80 480 0 720 32s480 32 720 8v40H0z"/></svg>';
}

// ---------------------------------------------------------------- request / response

function path(): string
{
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return '/' . trim($p, '/');
}

function nav_active(string $prefix, bool $exact = false): string
{
    $current = path();
    $on = $prefix === '/' || $exact ? $current === $prefix : ($current === $prefix || str_starts_with($current, $prefix . '/'));
    return $on ? ' active' : '';
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/** Only same-site paths, so ?next= can't send people to another site. */
function safe_next(?string $next, string $fallback = '/me'): string
{
    return is_string($next) && preg_match('#^/(?![/\\\\])#', $next) ? $next : $fallback;
}

function client_ip(): string
{
    // Vercel sets X-Real-IP to the visitor's address.
    return $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function input(string $key, string $default = ''): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : $default;
}

function view(string $name, array $data = [], string $layout = 'public', int $status = 200): void
{
    http_response_code($status);
    extract($data, EXTR_SKIP);
    ob_start();
    require ROOT . "/views/{$name}.php";
    $content = ob_get_clean();
    ob_start();
    require ROOT . "/views/layouts/{$layout}.php";
    $page = ob_get_clean();
    // Pages with a session (forms, signed-in) must never be stored by a browser or CDN.
    header('Cache-Control: ' . (session_status() === PHP_SESSION_ACTIVE ? 'private, no-store' : 'no-cache'));
    echo $page;
}

function render_error(int $status, string $title, string $text): void
{
    view('pages/error', ['title' => $title, 'status' => $status, 'text' => $text], 'public', $status);
}

// ---------------------------------------------------------------- session, CSRF, flash

/** True on /admin pages, which keep their own session (see session_ok). */
function in_admin_area(): bool
{
    return str_starts_with(path() . '/', '/admin/');
}

/**
 * Starts the session. With $create = false, only resumes an existing one (guests stay session-free).
 * Passenger pages and the /admin panel use separate cookies, so one browser can be signed in
 * as a passenger and as staff or admin at the same time.
 */
function session_ok(bool $create = true): bool
{
    static $ok = null;
    if ($ok === true) return true;
    [$name, $cookiePath] = in_admin_area() ? ['sc_ops', '/admin'] : ['sc_session', '/'];
    if (!$create && empty($_COOKIE[$name])) return false;
    if ($ok === false) return false;
    try {
        session_set_save_handler(new PgSessionHandler(), true);
        session_name($name);
        session_set_cookie_params(['lifetime' => 0, 'path' => $cookiePath, 'secure' => !IS_LOCAL, 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_probability', '0');  // pg_cron cleans old rows
        return $ok = session_start();
    } catch (Throwable $e) {
        error_log('Session unavailable: ' . $e->getMessage());
        return $ok = false;
    }
}

function csrf_token(): string
{
    if (!session_ok()) return '';
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!session_ok(false) || !is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        render_error(419, 'Page expired', 'Your session timed out. Go back, refresh the page and try again.');
        exit;
    }
}

function flash(string $type, string $message): void
{
    if (session_ok()) $_SESSION['flash'][] = [$type, $message];
}

function take_flashes(): array
{
    if (!session_ok(false)) return [];
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

// ---------------------------------------------------------------- database errors

/** Runs a read for a page; on database failure logs it and returns $fallback so the page still renders. */
function try_db(callable $fn, mixed $fallback): mixed
{
    try {
        return $fn();
    } catch (Throwable $e) {
        error_log('DB read failed: ' . $e->getMessage());
        return $fallback;
    }
}

/** Pulls the UPPER_CASE code raised by our Postgres functions out of a PDOException. */
function db_error_code(Throwable $e): ?string
{
    return preg_match('/ERROR:\s+([A-Z][A-Z_]+)\b/', $e->getMessage(), $m) ? $m[1] : null;
}

function error_message(?string $code): string
{
    return [
        'NOT_ENOUGH_SEATS'              => 'Sorry, not enough seats are left on this trip.',
        'BOOKING_CLOSED'                => 'Booking for this trip is closed.',
        'TOO_MANY_HOLDS'                => 'You already have unpaid bookings. Pay or cancel one first.',
        'EMAIL_NOT_VERIFIED'            => 'Please verify your email address first.',
        'BOOKING_NOT_FOUND'             => 'Booking not found.',
        'NOT_CANCELLABLE'               => 'This booking can no longer be cancelled.',
        'NOT_RESCHEDULABLE'             => 'Only confirmed bookings can be moved.',
        'RESCHEDULE_LIMIT'              => 'This booking was already moved once.',
        'RESCHEDULE_CLOSED'             => 'It is too close to departure to move this booking.',
        'DIFFERENT_ROUTE'               => 'You can only move to a trip on the same route.',
        'SAME_TRIP'                     => 'That is the same trip.',
        'TRIP_ALREADY_LEFT'             => 'This trip has already left.',
        'ALREADY_BOARDED'               => 'A passenger on this booking has already boarded.',
        'FORBIDDEN'                     => 'You are not allowed to do that.',
        'BAD_PAX_COUNT'                 => 'Too many passengers for one booking.',
        'BAD_FARE_TYPE'                 => 'Pick a fare type for every passenger.',
        'FARE_AGE_MISMATCH'             => "A passenger's age does not match their fare type.",
        'ID_REQUIRED'                   => 'Discounted fares need an ID number.',
        'NEEDS_PAYING_PASSENGER'        => 'Infants cannot travel alone. Add an adult.',
        'BAD_BIRTHDATE'                 => 'Check the birthdates.',
        'BAD_PASSENGER_NAME'            => 'Enter each passenger\'s full name.',
        'BAD_SEX'                       => 'Pick male or female for each passenger.',
        'TRIP_NOT_FOUND'                => 'Trip not found.',
        'TRIP_NOT_OPEN'                 => 'This trip can no longer be changed.',
        'TRIP_NOT_BOARDING'             => 'This trip is not boarding.',
        'TRIP_NOT_CANCELLABLE'          => 'This trip can no longer be cancelled.',
        'WRONG_TRIP'                    => 'This ticket is for a different trip.',
        'NOT_CONFIRMED'                 => 'This reservation is not active.',
        'CASH_NOT_RECEIVED'             => 'Scan the ticket and confirm cash received before check-in.',
        'FARE_CHANGED_RESCAN'           => 'The fare balance changed. Scan the ticket again before collecting cash.',
        'ALREADY_CHECKED_IN'            => 'Already checked in.',
        'REASON_REQUIRED'               => 'Write a reason.',
        'ONLY_LATER'                    => 'A trip can only be moved later, never earlier.',
        'BOAT_BUSY'                     => 'That boat is already on another trip at that time.',
        'BOAT_NOT_AVAILABLE'            => 'That boat is not active.',
        'CAPACITY_BELOW_BOOKED'         => 'That boat is too small for the seats already sold.',
        'CAPACITY_OVER_BOAT_LIMIT'      => "Capacity can't go above the boat's approved limit.",
        'BOAT_HAS_TRIPS_ABOVE_CAPACITY' => 'Open trips use more seats than that. Lower those trips first.',
    ][$code] ?? 'Something went wrong. Please try again.';
}

/** Turns a failed database call into a toast message, logging anything unexpected. */
function db_fail_message(Throwable $e): string
{
    if ($e instanceof UserError) return $e->getMessage();
    $code = db_error_code($e);
    if ($code === null) error_log('Unexpected error: ' . $e->getMessage());
    return error_message($code);
}
