<?php
declare(strict_types=1);

const RESERVATION_TABS = ['upcoming' => 'Upcoming', 'pending' => 'To pay', 'past' => 'Past', 'cancelled' => 'Cancelled'];

/** A passenger's bookings with passengers and display status. $ref limits it to one booking. */
function load_user_bookings(string $userId, ?string $ref = null): array
{
    // shortcut: no pagination; fine until a passenger has more than 300 bookings
    $bookings = q("select b.id, b.reference, b.status::text as status, b.channel::text as channel, b.pax_count, b.total_centavos,
                          b.hold_expires_at, b.cancel_type, b.cancel_reason, b.reschedule_count, b.created_at, b.confirmed_at,
                          t.id as trip_id, t.route_id, t.departure_at, t.arrival_at, t.status::text as trip_status,
                          o.name as origin, d.name as destination, v.name as via,
                          bt.name as boat_name, bt.photo_path as boat_photo, bt.amenities,
                          app.booking_net_paid(b.id) as net_paid,
                          (select coalesce(sum(r.amount_centavos), 0) from app.refunds r
                           join app.payments p on p.id = r.payment_id
                           where p.booking_id = b.id and r.status <> 'failed') as refunded,
                          (select count(*) from app.refunds r
                           join app.payments p on p.id = r.payment_id
                           where p.booking_id = b.id and r.status in ('pending', 'processing')) as refunds_open
                   from app.bookings b
                   join app.trips t on t.id = b.trip_id
                   join app.routes r on r.id = t.route_id
                   join app.ports o on o.id = r.origin_port_id
                   join app.ports d on d.id = r.destination_port_id
                   left join app.ports v on v.id = r.via_port_id
                   join app.boats bt on bt.id = t.boat_id
                   where b.user_id = ? and (?::text is null or b.reference = ?::text)
                   order by t.departure_at desc
                   limit 300", [$userId, $ref, $ref])->fetchAll();

    $passengers = [];
    if ($bookings) {
        $rows = q('select booking_id, id, full_name, fare_type, fare_centavos, boarding_status::text as boarding_status, checked_in_at
                   from app.booking_passengers where booking_id = any(?::bigint[]) order by id',
            [pg_int_array(array_column($bookings, 'id'))])->fetchAll();
        foreach ($rows as $p) $passengers[$p['booking_id']][] = $p;
    }
    $policy = q("select key, value from app.settings where key in ('cancel_cutoff_hours', 'cancel_fee_percent')")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($bookings as &$b) {
        $b['passengers'] = $passengers[$b['id']] ?? [];
        $b['view'] = booking_view($b, $policy);
    }
    return $bookings;
}

/** Display status, tab, and cancel rules for one booking. Mirrors app.cancel_booking. */
function booking_view(array $b, array $policy): array
{
    $now = time();
    $departs = strtotime($b['departure_at']);
    $holdLive = $b['status'] === 'held' && strtotime((string) $b['hold_expires_at']) > $now;
    $tripOpen = in_array($b['trip_status'], ['scheduled', 'boarding'], true) && $departs > $now;
    $boarded = isset($b['any_boarded']) ? (bool) $b['any_boarded'] : in_array('boarded', array_column($b['passengers'] ?? [], 'boarding_status'), true);

    [$tab, $label, $tone, $icon] = match (true) {
        $b['status'] === 'cancelled' && $b['cancel_type'] === 'operator' => ['cancelled', 'Trip cancelled', 'red', 'x-octagon'],
        $b['status'] === 'cancelled' => ['cancelled', 'Cancelled', 'red', 'x-circle'],
        $holdLive => ['pending', 'Awaiting payment', 'amber', 'hourglass-split'],
        $b['status'] !== 'confirmed' => ['past', 'Expired', 'grey', 'clock-history'],
        $tripOpen => ['upcoming', 'Confirmed', 'green', 'check-circle'],
        $boarded => ['past', 'Completed', 'violet', 'check2-all'],
        in_array($b['trip_status'], ['departed', 'arrived'], true) => ['past', 'No-show', 'grey', 'person-x'],
        default => ['past', 'Departed', 'grey', 'clock-history'],
    };

    $cutoffHours = (int) ($policy['cancel_cutoff_hours'] ?? 24);
    $fee = (int) ($policy['cancel_fee_percent'] ?? 10);
    $net = (int) $b['net_paid'];
    $refundText = match (true) {
        $b['status'] === 'held' => 'You have not paid yet. Your seats will be released.',
        $net <= 0 => 'Nothing was paid online, so there is nothing to refund.',
        $departs - $now >= $cutoffHours * 3600 => 'You get ' . money((int) round($net * (100 - $fee) / 100)) . " back (a {$fee}% fee applies).",
        default => "It is less than {$cutoffHours} hours before departure, so there is no refund.",
    };

    return [
        'tab' => $tab, 'label' => $label, 'tone' => $tone, 'icon' => $icon,
        'hold_live' => $holdLive,
        'cancellable' => $holdLive || ($b['status'] === 'confirmed' && $tripOpen && !$boarded),
        'movable' => $b['status'] === 'confirmed' && $tripOpen && !$boarded && (int) $b['reschedule_count'] < 1
            && $departs - $now >= $cutoffHours * 3600,
        'refund_text' => $refundText,
        'show_ticket' => $b['status'] === 'confirmed' && $tripOpen,
    ];
}

function unread_count(string $userId): int
{
    return (int) try_db(fn() => q('select count(*) from app.notifications where user_id = ? and read_at is null', [$userId])->fetchColumn(), 0);
}

// ---------------------------------------------------------------- dashboard

function me_dashboard(): void
{
    $user = require_login();
    $bookings = load_user_bookings($user['id']);
    $counts = array_fill_keys(array_keys(RESERVATION_TABS), 0);
    foreach ($bookings as $b) $counts[$b['view']['tab']]++;
    $upcoming = array_values(array_filter($bookings, fn($b) => $b['view']['tab'] === 'upcoming'));
    usort($upcoming, fn($x, $y) => strcmp($x['departure_at'], $y['departure_at']));
    $pending = array_values(array_filter($bookings, fn($b) => $b['view']['tab'] === 'pending'));

    view('me/dashboard', [
        'title' => 'Dashboard',
        'user' => $user,
        'counts' => $counts,
        'total' => count($bookings),
        'next' => $upcoming[0] ?? null,
        'pending' => $pending,
        'recent' => array_slice($bookings, 0, 4),
        'ports' => q('select id, name from app.ports where is_active order by name')->fetchAll(),
        'destinations' => q("select d.id, d.name, min(r.base_fare_centavos) as fare, min(r.duration_minutes) as minutes
                             from app.routes r join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
                             where r.is_active and o.name = 'Caluya' group by d.id, d.name order by d.name")->fetchAll(),
        'advisories' => active_advisories(),
    ], 'app');
}

// ---------------------------------------------------------------- book a trip

function me_book(): void
{
    $user = require_login();
    view('me/book', ['title' => 'Book a Trip', 'user' => $user, 'base' => '/me/book'] + schedule_data(), 'app');
}

function load_trip_for_booking(int $tripId): ?array
{
    return q('select ta.*, b.amenities from app.trip_availability ta join app.boats b on b.id = ta.boat_id where ta.id = ?', [$tripId])->fetch() ?: null;
}

function me_book_form(string $tripId, array $errors = [], array $old = []): void
{
    $user = require_login();
    $trip = load_trip_for_booking((int) $tripId);
    if (!$trip) {
        render_error(404, 'Trip not found', 'This trip does not exist.');
        return;
    }
    $settings = q('select key, value from app.settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $open = $trip['status'] === 'scheduled'
        && time() < strtotime($trip['departure_at']) - (int) $settings['online_cutoff_minutes'] * 60
        && (int) $trip['seats_left'] > 0;
    $pax = (int) ($old['pax'] ?? $_GET['pax'] ?? 1);
    $pax = max(1, min($pax, (int) $settings['max_pax_per_booking'], max(1, (int) $trip['seats_left'])));

    view('me/book-form', [
        'title' => 'Passenger Details',
        'user' => $user,
        'trip' => $trip,
        'open' => $open,
        'pax' => $pax,
        'maxPax' => min((int) $settings['max_pax_per_booking'], max(1, (int) $trip['seats_left'])),
        'holdMinutes' => (int) $settings['hold_minutes'],
        'fares' => q('select code, label, discount_percent, requires_id, min_age, max_age from app.fare_types where is_active order by sort_order')->fetchAll(),
        'errors' => $errors,
        'old' => $old,
        'key' => $old['key'] ?? uuid4(),
    ], 'app', $errors ? 422 : 200);
}

function me_book_submit(string $tripId): void
{
    $user = require_login();
    $trip = load_trip_for_booking((int) $tripId);
    if (!$trip) {
        render_error(404, 'Trip not found', 'This trip does not exist.');
        return;
    }
    [$list, $errors, $old] = collect_passengers($trip, true);
    if (empty($_POST['consent'])) $errors['consent'] = 'Please agree to continue.';
    $key = $old['key'];

    if (!$errors) {
        try {
            $id = (int) q("select app.book_seats(?, ?, ?, ?::jsonb, 'online', ?)",
                [$user['id'], $user['id'], (int) $tripId, json_encode($list), $key])->fetchColumn();
            $ref = q('select reference from app.bookings where id = ?', [$id])->fetchColumn();
            flash('success', 'Seats held. Pay now to confirm your trip.');
            redirect('/me/reservations/' . $ref);
        } catch (PDOException $e) {
            $errors['form'] = db_fail_message($e);
        }
    }
    flash('error', $errors['form'] ?? 'Please check the highlighted fields.');
    me_book_form($tripId, $errors, $old);
}

/**
 * Reads and checks the passenger rows posted by the booking form (passenger app and walk-in counter).
 * Friendly per-passenger messages here; app.book_seats checks the same rules again.
 * Returns [passengers for book_seats, field errors, old input for re-showing the form].
 */
function collect_passengers(array $trip, bool $contactRequired): array
{
    $fares = q('select code, label, requires_id, min_age, max_age from app.fare_types where is_active')->fetchAll(PDO::FETCH_UNIQUE);
    $pax = max(1, min(10, (int) input('pax', '1')));
    $old = ['pax' => $pax, 'key' => input('key'), 'p' => [], 'mobile' => input('mobile'),
            'emergency_name' => input('emergency_name'), 'emergency_mobile' => input('emergency_mobile')];
    $errors = [];
    $travelDate = new DateTimeImmutable(ph_time($trip['departure_at'], 'Y-m-d'));
    $list = [];

    for ($i = 0; $i < $pax; $i++) {
        $p = [];
        foreach (['full_name', 'sex', 'birthdate', 'fare_type', 'id_number', 'nationality'] as $k) {
            $p[$k] = is_string($_POST['p'][$i][$k] ?? null) ? trim($_POST['p'][$i][$k]) : '';
        }
        $old['p'][$i] = $p;
        $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $p['birthdate']);
        $age = $birth ? $birth->diff($travelDate)->y : null;
        $fare = $fares[$p['fare_type']] ?? null;
        if (mb_strlen($p['full_name']) < 2 || mb_strlen($p['full_name']) > 100) $errors["p{$i}.full_name"] = 'Enter the full name.';
        if (!in_array($p['sex'], ['M', 'F'], true)) $errors["p{$i}.sex"] = 'Pick one.';
        if (!$birth || $birth > $travelDate || $age > 120) $errors["p{$i}.birthdate"] = 'Enter a valid birthdate.';
        if (!$fare) $errors["p{$i}.fare_type"] = 'Pick a fare type.';
        elseif ($age !== null && (($fare['min_age'] !== null && $age < $fare['min_age']) || ($fare['max_age'] !== null && $age > $fare['max_age']))) {
            $errors["p{$i}.fare_type"] = "Age {$age} does not fit {$fare['label']}.";
        }
        if ($fare && $fare['requires_id'] && $p['id_number'] === '') $errors["p{$i}.id_number"] = 'ID number needed for this fare.';
        $list[] = $p + ($i === 0 ? ['mobile' => ph_mobile($old['mobile']) ?? '', 'emergency_name' => $old['emergency_name'],
                                    'emergency_mobile' => ph_mobile($old['emergency_mobile']) ?? ''] : []);
    }
    if (($contactRequired || $old['mobile'] !== '') && ph_mobile($old['mobile']) === null) $errors['mobile'] = 'Use a PH mobile number, like 0917 123 4567.';
    if ($old['emergency_mobile'] !== '' && ph_mobile($old['emergency_mobile']) === null) $errors['emergency_mobile'] = 'Use a PH mobile number.';
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $old['key'])) $errors['form'] = 'The form expired. Please try again.';
    return [$list, $errors, $old];
}

// ---------------------------------------------------------------- my bookings

function my_reservations(): void
{
    $user = require_login();
    $bookings = load_user_bookings($user['id']);
    $counts = array_fill_keys(array_keys(RESERVATION_TABS), 0);
    foreach ($bookings as $b) $counts[$b['view']['tab']]++;

    $tab = array_key_exists($_GET['tab'] ?? '', RESERVATION_TABS) ? $_GET['tab'] : 'upcoming';
    $search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $list = array_values(array_filter($bookings, fn($b) => $b['view']['tab'] === $tab && ($search === ''
        || mb_stripos($b['reference'] . ' ' . $b['origin'] . ' ' . $b['destination'], $search) !== false)));
    if (in_array($tab, ['upcoming', 'pending'], true)) {
        usort($list, fn($x, $y) => strcmp($x['departure_at'], $y['departure_at']));  // soonest first
    }

    view('me/reservations', [
        'title' => 'My Bookings', 'user' => $user, 'list' => $list, 'tab' => $tab, 'search' => $search,
        'counts' => $counts, 'total' => count($bookings),
    ], 'app');
}

function me_booking(string $ref): void
{
    $user = require_login();
    $b = load_user_bookings($user['id'], $ref)[0] ?? null;
    if (!$b) {
        render_error(404, 'Booking not found', 'Check the reference, or open My Bookings.');
        return;
    }
    view('me/booking', [
        'title' => $ref, 'user' => $user, 'b' => $b,
        'fareLabels' => q('select code, label from app.fare_types')->fetchAll(PDO::FETCH_KEY_PAIR),
        'paying' => isset($_GET['paid']) && $b['status'] === 'held',
    ], 'app');
}

function my_reservation_cancel(): void
{
    $user = require_login();
    $ref = strtoupper(input('reference'));
    $back = safe_next(input('back'), '/me/reservations');

    $id = q('select id from app.bookings where reference = ? and user_id = ?', [$ref, $user['id']])->fetchColumn();
    if (!$id) {
        flash('error', 'Booking not found.');
        redirect($back);
    }
    try {
        $refund = (int) q('select app.cancel_booking(?, ?, ?)', [$id, $user['id'], 'Cancelled by passenger'])->fetchColumn();
        flash('success', $refund > 0
            ? "Booking {$ref} cancelled. Your refund of " . money($refund) . ' is being processed.'
            : "Booking {$ref} cancelled.");
    } catch (PDOException $e) {
        flash('error', db_fail_message($e));
    }
    redirect($back);
}

function me_pay(string $ref): void
{
    $user = require_login();
    $back = '/me/reservations/' . $ref;
    if (!paymongo_enabled()) {
        flash('error', 'Online payment is not set up yet. Please pay at the port ticket counter.');
        redirect($back);
    }
    try {
        $url = tx(function () use ($ref, $user, $back) {
            $b = q("select b.id, b.status::text as status, b.hold_expires_at > now() as live, b.total_centavos, b.pax_count,
                           o.name || ' to ' || d.name as route, t.departure_at
                    from app.bookings b join app.trips t on t.id = b.trip_id join app.routes r on r.id = t.route_id
                    join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
                    where b.reference = ? and b.user_id = ? for update of b", [$ref, $user['id']])->fetch();
            if (!$b) throw new UserError('Booking not found.');
            if ($b['status'] !== 'held' || !$b['live']) throw new UserError('This booking is no longer waiting for payment.');

            // Reuse an open checkout so one booking can't be paid in two tabs.
            $open = q("select raw->'data'->'attributes'->>'checkout_url' from app.payments
                       where booking_id = ? and provider = 'paymongo' and status = 'pending' order by id desc limit 1", [$b['id']])->fetchColumn();
            if ($open) return $open;

            $site = rtrim(env('APP_URL') ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
            $res = paymongo('POST', 'checkout_sessions', ['data' => ['attributes' => [
                'line_items' => [[
                    'currency' => 'PHP', 'amount' => (int) $b['total_centavos'], 'quantity' => 1,
                    'name' => "{$b['route']} · " . ph_time($b['departure_at'], 'M j, g:i A') . " · {$b['pax_count']} pax",
                ]],
                'payment_method_types' => ['gcash', 'paymaya', 'card'],
                'description' => "SakayCaluya booking {$ref}",
                'reference_number' => $ref,
                'success_url' => "{$site}{$back}?paid=1",
                'cancel_url' => "{$site}{$back}",
                'send_email_receipt' => true,
                'show_line_items' => true,
                'metadata' => ['booking_reference' => $ref],
            ]]]);
            q("insert into app.payments (booking_id, provider, checkout_session_id, amount_centavos, raw, created_by)
               values (?, 'paymongo', ?, ?, ?::jsonb, ?)", [$b['id'], $res['data']['id'], $b['total_centavos'], json_encode($res), $user['id']]);
            return $res['data']['attributes']['checkout_url'];
        }, $user['id']);
    } catch (Throwable $e) {
        if (!$e instanceof UserError) error_log('Start payment failed: ' . $e->getMessage());
        flash('error', $e instanceof UserError ? $e->getMessage() : 'We could not open the payment page. Please try again.');
        redirect($back);
    }
    if (!is_string($url) || !str_starts_with($url, 'https://')) redirect($back);
    redirect($url);
}

function me_pay_check(string $ref): void
{
    $user = require_login();
    $back = '/me/reservations/' . $ref;
    $session = q("select p.checkout_session_id from app.payments p join app.bookings b on b.id = p.booking_id
                  where b.reference = ? and b.user_id = ? and p.provider = 'paymongo' order by p.id desc limit 1",
        [$ref, $user['id']])->fetchColumn();
    if (!$session || !paymongo_enabled()) {
        flash('info', 'No online payment found for this booking yet.');
        redirect($back);
    }
    try {
        $result = paymongo_sync($session);
        flash($result === null ? 'info' : 'success', match ($result) {
            null => 'Payment not received yet. If you paid, wait a minute and check again.',
            'CONFIRMED', 'ALREADY_PROCESSED' => 'Payment received. Your trip is confirmed.',
            default => 'Payment received, but the seats were gone. A full refund is on its way.',
        });
    } catch (Throwable $e) {
        error_log('Payment check failed: ' . $e->getMessage());
        flash('error', 'Could not check the payment right now. Try again in a minute.');
    }
    redirect($back);
}

function me_reschedule(string $ref): void
{
    $user = require_login();
    $b = load_user_bookings($user['id'], $ref)[0] ?? null;
    if (!$b || !$b['view']['movable']) {
        flash('error', $b ? 'This booking cannot be moved.' : 'Booking not found.');
        redirect('/me/reservations' . ($b ? '/' . $ref : ''));
    }
    $trips = q("select ta.* from app.trip_availability ta
                where ta.route_id = ? and ta.id <> ? and ta.status = 'scheduled' and ta.seats_left >= ?
                  and ta.departure_at > now() + make_interval(mins => app.setting_int('online_cutoff_minutes'))
                  and ta.departure_at < now() + interval '14 days'
                order by ta.departure_at limit 40", [$b['route_id'], $b['trip_id'], $b['pax_count']])->fetchAll();
    view('me/reschedule', ['title' => 'Move Trip', 'user' => $user, 'b' => $b, 'trips' => $trips], 'app');
}

function me_reschedule_submit(string $ref): void
{
    $user = require_login();
    $id = q('select id from app.bookings where reference = ? and user_id = ?', [$ref, $user['id']])->fetchColumn();
    try {
        if (!$id) throw new UserError('Booking not found.');
        q('select app.reschedule_booking(?, ?, ?)', [$id, (int) input('trip_id'), $user['id']]);
        flash('success', 'Trip changed. Your ticket is updated.');
        redirect('/me/reservations/' . $ref);
    } catch (Throwable $e) {
        flash('error', db_fail_message($e));
        redirect('/me/reservations/' . $ref . '/move');
    }
}

// ---------------------------------------------------------------- notifications

/** [icon, tone, title] for a notification template. */
function notification_meta(string $template): array
{
    return [
        'booking_confirmed'   => ['check-circle', 'green', 'Booking confirmed'],
        'booking_cancelled'   => ['x-circle', 'red', 'Booking cancelled'],
        'booking_rescheduled' => ['arrow-left-right', 'blue', 'Trip changed'],
        'trip_cancelled'      => ['x-octagon', 'red', 'Trip cancelled by operator'],
        'trip_delayed'        => ['clock-history', 'amber', 'Trip delayed'],
        'payment_refunded'    => ['arrow-counterclockwise', 'violet', 'Payment refunded'],
    ][$template] ?? ['bell', 'blue', 'Update'];
}

function me_notifications(): void
{
    $user = require_login();
    $items = q("select n.id, n.template, n.payload, n.created_at, n.read_at, b.reference,
                       o.name as origin, d.name as destination, t.departure_at
                from app.notifications n
                left join app.bookings b on b.id = n.booking_id
                left join app.trips t on t.id = b.trip_id
                left join app.routes r on r.id = t.route_id
                left join app.ports o on o.id = r.origin_port_id
                left join app.ports d on d.id = r.destination_port_id
                where n.user_id = ? and n.channel = 'email'
                order by n.created_at desc limit 100", [$user['id']])->fetchAll();
    view('me/notifications', ['title' => 'Notifications', 'user' => $user, 'items' => $items], 'app');
}

function me_notifications_read(): void
{
    $user = require_login();
    q('update app.notifications set read_at = now() where user_id = ? and read_at is null', [$user['id']]);
    flash('success', 'All caught up.');
    redirect('/me/notifications');
}

// ---------------------------------------------------------------- profile

function me_profile(array $errors = [], array $old = []): void
{
    $user = require_login();
    $stats = q("select count(*) filter (where status = 'confirmed') as trips, coalesce(sum(pax_count) filter (where status = 'confirmed'), 0) as seats
                from app.bookings where user_id = ?", [$user['id']])->fetch();
    view('me/profile', ['title' => 'Profile', 'user' => $user, 'errors' => $errors, 'old' => $old ?: $user, 'stats' => $stats],
        'app', $errors ? 422 : 200);
}

function me_profile_save(): void
{
    $user = require_login();
    $in = [];
    foreach (['full_name', 'mobile', 'address', 'emergency_name', 'emergency_mobile'] as $k) $in[$k] = input($k);
    $errors = [];
    if (mb_strlen($in['full_name']) < 2 || mb_strlen($in['full_name']) > 100) $errors['full_name'] = 'Enter your full name.';
    $mobile = ph_mobile($in['mobile']);
    if ($mobile === null) $errors['mobile'] = 'Use a PH mobile number, like 0917 123 4567.';
    if (mb_strlen($in['address']) > 200) $errors['address'] = 'Keep it under 200 characters.';
    if (mb_strlen($in['emergency_name']) > 100) $errors['emergency_name'] = 'Keep it under 100 characters.';
    $emergency = $in['emergency_mobile'] === '' ? null : ph_mobile($in['emergency_mobile']);
    if ($in['emergency_mobile'] !== '' && $emergency === null) $errors['emergency_mobile'] = 'Use a PH mobile number.';
    if ($errors) {
        me_profile($errors, $in + ['email' => $user['email']]);
        return;
    }
    tx(fn() => q('update app.profiles set full_name = ?, mobile = ?, address = ?, emergency_name = ?, emergency_mobile = ? where id = ?',
        [$in['full_name'], $mobile, $in['address'] ?: null, $in['emergency_name'] ?: null, $emergency, $user['id']]), $user['id']);
    flash('success', 'Profile saved.');
    redirect('/me/profile');
}

function me_password_save(): void
{
    $user = require_login();
    $new = input('new_password');
    if (strlen($new) < 8 || strlen($new) > 72 || $new !== input('new_password_confirm')) {
        flash('error', strlen($new) < 8 || strlen($new) > 72 ? 'New password needs 8 to 72 characters.' : 'New passwords do not match.');
        redirect('/me/profile#security');
    }
    [, $error, $token] = check_password($user['email'], input('current_password'));
    if ($error || !$token) {
        flash('error', $error === 'Wrong email or password.' ? 'Your current password is wrong.' : ($error ?? AUTH_DOWN));
        redirect('/me/profile#security');
    }
    [$status, $res] = supabase_auth('user', ['password' => $new], 'PUT', $token);
    flash($status === 200 ? 'success' : 'error', $status === 200 ? 'Password changed.' : ($res['msg'] ?? AUTH_DOWN));
    redirect('/me/profile#security');
}

// ---------------------------------------------------------------- help

function me_help(array $errors = [], array $old = []): void
{
    $user = require_login();
    $settings = try_db(fn() => q('select key, value from app.settings')->fetchAll(PDO::FETCH_KEY_PAIR), []);
    view('me/help', ['title' => 'Help', 'user' => $user, 'errors' => $errors, 'old' => $old,
        'settings' => $settings + ['online_cutoff_minutes' => 60, 'hold_minutes' => 15, 'cancel_cutoff_hours' => 24, 'cancel_fee_percent' => 10]],
        'app', $errors ? 422 : 200);
}

function me_help_submit(): void
{
    $user = require_login();
    $in = contact_input();
    $in['name'] = $user['full_name'] ?: $in['name'];
    $in['email'] = $user['email'];
    $errors = save_contact_message($in);
    if (!$errors) {
        flash('success', 'Message sent. We reply within 1 business day.');
        redirect('/me/help');
    }
    me_help($errors, $in);
}
