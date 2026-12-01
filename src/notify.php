<?php
declare(strict_types=1);

/*
 * Booking notices. app.notifications is both the passenger's Notifications tab and an email outbox:
 * the database queues a row (app.queue_booking_email) and flush_notifications() emails the pending ones.
 * shortcut: emails go out during normal page requests (after actions and on admin pages), not from a background
 * job; add a scheduled job if notices must go out while nobody is using the site.
 */

/** Adds a notice for the booking's passenger (no row for walk-ins, who have no account). */
function queue_notice(int $bookingId, string $template, array $payload = []): void
{
    q('select app.queue_booking_email(?, ?, ?::jsonb)', [$bookingId, $template, json_encode((object) $payload)]);
}

/** Emails up to $limit pending notices. Each is tried at most 3 times; a failed email never breaks the page. */
function flush_notifications(int $limit = 10): void
{
    try {
        // Claim rows first (attempts + 1) so two requests never send the same email.
        $rows = q("update app.notifications set attempts = attempts + 1
                   where id in (select id from app.notifications
                                where status = 'pending' and channel = 'email' and attempts < 3
                                  and created_at > now() - interval '3 days'
                                order by id limit ? for update skip locked)
                   returning id, template, to_address, payload, booking_id, attempts", [$limit])->fetchAll();
    } catch (Throwable $e) {
        error_log('flush_notifications: ' . $e->getMessage());
        return;
    }
    foreach ($rows as $n) {
        $msg = null;
        $sent = false;
        try {
            $msg = notice_email($n);
            $sent = $msg !== null && send_mail($n['to_address'], $msg[0], $msg[1]);
        } catch (Throwable $e) {
            error_log('Notice email failed: ' . $e->getMessage());
        }
        $status = $sent ? 'sent' : ((int) $n['attempts'] >= 3 || $msg === null ? 'failed' : 'pending');
        q('update app.notifications set status = ?, sent_at = ' . ($sent ? 'now()' : 'null') . ', last_error = ? where id = ?',
            [$status, $sent ? null : ($msg === null ? 'Booking not found' : 'Email not sent'), $n['id']]);
    }
}

/** Subject and message (see views/emails/message.php) for one queued notice, or null if its booking is gone. */
function notice_email(array $n): ?array
{
    $b = q("select b.reference, b.pax_count, b.total_centavos, o.name as origin, d.name as destination,
                   t.departure_at, bt.name as boat_name
            from app.bookings b join app.trips t on t.id = b.trip_id join app.routes r on r.id = t.route_id
            join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
            join app.boats bt on bt.id = t.boat_id
            where b.id = ?", [$n['booking_id']])->fetch();
    if (!$b) return null;
    $p = json_decode((string) $n['payload'], true) ?: [];
    $ref = $b['reference'];
    $route = "{$b['origin']} → {$b['destination']}";
    $trip = $route . ' · ' . ph_time($b['departure_at'], 'D, M j, Y · g:i A');
    $pax = (int) $b['pax_count'] . ' passenger' . ((int) $b['pax_count'] === 1 ? '' : 's');
    $site = rtrim(env('APP_URL') ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');

    [$subject, $heading, $intro, $note] = match ($n['template']) {
        'booking_confirmed' => ["Reserved: {$route} · {$ref}", 'Your seats are reserved',
            "{$trip} · {$b['boat_name']} · {$pax}. Your booking reference:",
            'Show the QR to the collector at the port, then pay ' . money($b['total_centavos'])
                . ' in cash. You can cancel within ' . CANCEL_WINDOW_MINUTES . ' minutes after booking.'],
        'checked_in' => ["Checked in: {$ref}", "You're checked in",
            $trip . '. ' . (!empty($p['cash_centavos']) ? money($p['cash_centavos']) . ' cash received. ' : '') . 'Have a safe trip!',
            'Keep this email as your receipt.'],
        'booking_cancelled' => ["Cancelled: {$ref}", 'Your booking is cancelled', "{$trip} · {$pax}.",
            !empty($p['refund_centavos']) ? 'Refund of ' . money($p['refund_centavos']) . ' is on its way.' : 'No fare was collected, so there is nothing to refund.'],
        'booking_rescheduled' => ["Trip changed: {$ref}", 'Your trip was changed', "New trip: {$trip}.", 'Your QR ticket stays the same.'],
        'trip_cancelled' => ["Trip cancelled: {$ref}", 'Your trip was cancelled',
            "{$trip} was cancelled by the operator" . (!empty($p['reason']) ? ': ' . $p['reason'] : '') . '.',
            'Any fare we collected will be refunded. You can book another trip anytime.'],
        'trip_delayed' => ["Trip delayed: {$ref}", 'Your trip is delayed',
            isset($p['new_departure']) ? 'New departure: ' . ph_time($p['new_departure'], 'D, M j · g:i A') . '.' : "New time: {$trip}.",
            "{$route}. Your QR ticket stays the same."],
        'payment_refunded' => ["Refund: {$ref}", 'Your refund is on its way', "For {$trip}.", ''],
        default => ["Booking update: {$ref}", 'Booking update', $trip, ''],
    };
    return [$subject, [
        'heading' => $heading, 'intro' => $intro, 'note' => $note,
        'code' => $n['template'] === 'booking_confirmed' ? $ref : null,
        'button' => [$n['template'] === 'booking_confirmed' ? 'Open my QR ticket' : 'Open my booking', "{$site}/me/reservations/{$ref}"],
    ]];
}
