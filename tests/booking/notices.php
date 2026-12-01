<?php
declare(strict_types=1);
// Booking notices: pending rows are emailed once, marked sent, and retried at most 3 times.
define('ROOT', dirname(__DIR__, 2));
const CANCEL_WINDOW_MINUTES = 15;
function env(string $k, ?string $d = null): ?string { return $k === 'APP_URL' ? 'https://example.test' : $d; }
function money(int|string|null $c): string { return '₱' . number_format((int) $c / 100, 2); }
function ph_time(string $ts, string $f): string { return (new DateTimeImmutable($ts))->format($f); }
class Result {
    public function __construct(private mixed $d) {}
    function fetch(): mixed { return $this->d; }
    function fetchAll(): array { return $this->d; }
}
$GLOBALS['pending'] = [];
$GLOBALS['updates'] = [];
$GLOBALS['mails'] = [];
$GLOBALS['mail_ok'] = true;
function q(string $sql, array $p = []): Result {
    if (str_starts_with(trim($sql), 'update app.notifications set attempts')) {
        $rows = $GLOBALS['pending'];
        $GLOBALS['pending'] = [];
        return new Result($rows);
    }
    if (str_starts_with(trim($sql), 'update app.notifications set status')) { $GLOBALS['updates'][] = $p; return new Result([]); }
    if (str_contains($sql, 'from app.bookings b')) {
        return new Result($p[0] === 404 ? false : ['reference' => 'SC-ABC123', 'pax_count' => 2, 'total_centavos' => 16000,
            'origin' => 'Caluya', 'destination' => 'Semirara', 'departure_at' => '2026-12-04 06:00:00+08', 'boat_name' => 'MB Test']);
    }
    return new Result([]);
}
function send_mail(string $to, string $subject, array $msg): bool { $GLOBALS['mails'][] = [$to, $subject, $msg]; return $GLOBALS['mail_ok']; }
require ROOT . '/src/notify.php';
function check(bool $ok, string $m): void { if (!$ok) { fwrite(STDERR, "FAIL - $m\n"); exit(1); } echo "ok - $m\n"; }

$row = fn(int $id, string $tpl, array $payload = [], int $attempts = 1, int $booking = 1) =>
    ['id' => $id, 'template' => $tpl, 'to_address' => 'p@example.test', 'payload' => json_encode($payload), 'booking_id' => $booking, 'attempts' => $attempts];

$GLOBALS['pending'] = [$row(1, 'booking_confirmed'), $row(2, 'checked_in', ['cash_centavos' => 16000])];
flush_notifications();
check(count($GLOBALS['mails']) === 2 && str_contains($GLOBALS['mails'][0][1], 'SC-ABC123'), 'Pending notices are emailed with the booking reference');
check($GLOBALS['mails'][0][2]['code'] === 'SC-ABC123' && str_contains($GLOBALS['mails'][0][2]['button'][1], '/me/reservations/SC-ABC123'), 'Reservation email shows the reference and links to the QR ticket');
check(str_contains($GLOBALS['mails'][1][2]['intro'], '₱160.00 cash received'), 'Check-in email says how much cash was received');
check($GLOBALS['updates'][0][0] === 'sent' && $GLOBALS['updates'][1][0] === 'sent', 'Sent notices are marked sent');

$GLOBALS['updates'] = []; $GLOBALS['mails'] = []; $GLOBALS['mail_ok'] = false;
$GLOBALS['pending'] = [$row(3, 'trip_delayed', ['new_departure' => '2026-12-04 08:00:00+08'], 1), $row(4, 'trip_cancelled', ['reason' => 'Signal No. 2'], 3)];
flush_notifications();
check($GLOBALS['updates'][0][0] === 'pending' && $GLOBALS['updates'][1][0] === 'failed', 'A failed email is retried, and given up after the third try');
check(str_contains($GLOBALS['mails'][1][2]['intro'], 'Signal No. 2'), 'Trip cancellation email gives the reason');

$GLOBALS['updates'] = []; $GLOBALS['mails'] = []; $GLOBALS['mail_ok'] = true;
$GLOBALS['pending'] = [$row(5, 'booking_cancelled', [], 1, 404)];
flush_notifications();
check(!$GLOBALS['mails'] && $GLOBALS['updates'][0][0] === 'failed', 'A notice whose booking is gone is not emailed');
