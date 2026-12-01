<?php
declare(strict_types=1);

/** Read-only ticket inspection. Cash is recorded only by the separate confirmation. */
function load_boarding_ticket(string $ref, int $tripId): array
{
    $b = q("select b.reference, b.trip_id, b.status::text, b.pax_count, b.total_centavos,
                   t.status::text as trip_status, app.booking_net_paid(b.id) as net_paid,
                   (select count(*) from app.booking_passengers bp where bp.booking_id=b.id and bp.boarding_status='not_boarded') as remaining
            from app.bookings b join app.trips t on t.id=b.trip_id where b.reference=?", [$ref])->fetch();
    if (!$b) throw new UserError('Booking not found.');
    if ((int) $b['trip_id'] !== $tripId) throw new UserError('This ticket is for a different trip.');
    if ($b['status'] !== 'confirmed') throw new UserError('This reservation is not active.');
    if (!in_array($b['trip_status'], ['scheduled', 'boarding'], true)) throw new UserError('This trip is not boarding.');
    if ((int) $b['remaining'] < 1) throw new UserError('All passengers on this ticket are already checked in.');
    $b['due'] = max(0, (int) $b['total_centavos'] - (int) $b['net_paid']);
    $b['passengers'] = q('select bp.full_name, ft.label as fare_label, bp.id_number from app.booking_passengers bp
                         join app.fare_types ft on ft.code=bp.fare_type join app.bookings b on b.id=bp.booking_id
                         where b.reference=? order by bp.id', [$ref])->fetchAll();
    return $b;
}

function create_boarding_review(array $ticket, int $tripId, string $actorId): array
{
    return $_SESSION['boarding_scans'][$tripId] = [
        'token' => bin2hex(random_bytes(24)), 'reference' => $ticket['reference'],
        'trip_id' => $tripId, 'actor_id' => $actorId, 'due' => $ticket['due'], 'expires_at' => time() + 600,
    ];
}

/** The random review token is separate from CSRF and tied to the scanned fare. */
function confirm_boarding_review(int $tripId, string $actorId): string
{
    $review = $_SESSION['boarding_scans'][$tripId] ?? null;
    if (!$review || $review['actor_id'] !== $actorId || $review['trip_id'] !== $tripId
        || $review['expires_at'] < time() || $review['reference'] !== strtoupper(input('reference'))
        || !hash_equals($review['token'], input('scan_token'))) {
        throw new UserError('Scan the ticket first, then review the fare before check-in.');
    }
    if ($review['due'] > 0 && input('cash_received') !== '1') {
        throw new UserError('Confirm that you received the cash before checking in.');
    }
    $n = (int) q('select app.collect_cash_and_check_in(?, ?, ?, ?)',
        [$review['reference'], $tripId, $actorId, $review['due']])->fetchColumn();
    q("select app.queue_booking_email(b.id, 'checked_in', ?::jsonb) from app.bookings b where b.reference = ?",
        [json_encode(['cash_centavos' => $review['due'], 'passengers' => $n]), $review['reference']]);
    unset($_SESSION['boarding_scans'][$tripId]);
    return $review['reference'] . ": {$n} passenger" . ($n === 1 ? '' : 's') . ' checked in. '
        . ($review['due'] > 0 ? 'Cash received.' : 'Fare already settled.');
}
