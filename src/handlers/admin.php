<?php
declare(strict_types=1);

// [href, icon, label, lowest role that sees it]
const ADMIN_NAV = [
    'Main' => [
        ['/admin', 'grid-1x2', 'Dashboard', 'staff'],
        ['/admin/bookings', 'ticket-perforated', 'Bookings', 'staff'],
        ['/admin/trips', 'qr-code-scan', 'Trips & Check-in', 'staff'],
    ],
    'Fleet & Routes' => [
        ['/admin/boats', 'life-preserver', 'Boats', 'admin'],
        ['/admin/routes', 'signpost-split', 'Routes & Ports', 'admin'],
        ['/admin/schedules', 'clock', 'Schedules', 'admin'],
    ],
    'Finance' => [
        ['/admin/reports', 'bar-chart-line', 'Reports', 'admin'],
    ],
    'People' => [
        ['/admin/passengers', 'people', 'Passengers', 'admin'],
        ['/admin/messages', 'chat-dots', 'Messages', 'admin'],
    ],
];

function admin_view(string $name, string $title, string $pageIcon, array $data = [], int $status = 200): void
{
    flush_notifications(5);  // catch up on notices left from earlier (for example a big trip cancellation)
    view("admin/{$name}", ['title' => $title, 'pageIcon' => $pageIcon] + $data, 'admin', $status);
}

/** Manila date range [start, end) as ISO strings for a Y-m-d day. */
function day_range(string $ymd): array
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('Asia/Manila'))
        ?: new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    return [$d, $d->format(DATE_ATOM), $d->modify('+1 day')->format(DATE_ATOM)];
}

/** Runs an admin action; turns database rule errors into a toast. */
function admin_try(callable $fn, string $success, string $back): never
{
    try {
        $result = $fn();
        flash('success', is_string($result) && $result !== '' ? $result : $success);
        flush_notifications(10);  // cancellations, delays and check-ins email the passengers
    } catch (Throwable $e) {
        flash('error', ($e instanceof PDOException && $e->getCode() === '23505') ? 'That already exists.' : db_fail_message($e));
    }
    redirect($back);
}

function pg_text_array(array $items): string
{
    return '{' . implode(',', array_map(fn($s) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"', $items)) . '}';
}

// ---------------------------------------------------------------- dashboard

function admin_dashboard(): void
{
    $user = require_staff();
    [, $d0, $d1] = day_range('');
    $m = q("select
              (select count(*) from app.trips where departure_at >= ?::timestamptz and departure_at < ?::timestamptz and status <> 'cancelled') as trips_today,
              (select coalesce(sum(b.pax_count), 0) from app.bookings b join app.trips t on t.id = b.trip_id
                where t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz and b.status = 'confirmed') as pax_today,
              (select count(*) from app.bookings where created_at >= ?::timestamptz) as bookings_today,
              (select coalesce(sum(amount_centavos), 0) from app.payments where status = 'paid' and paid_at >= ?::timestamptz) as revenue_today,
              (select count(*) from app.bookings where status = 'held' and hold_expires_at > now()) as holds_live,
              (select count(*) from app.refunds where status in ('pending', 'processing')) as refunds_open",
        [$d0, $d1, $d0, $d1, $d0, $d0])->fetch();

    $today = q('select * from app.trip_availability where departure_at >= ?::timestamptz and departure_at < ?::timestamptz order by departure_at', [$d0, $d1])->fetchAll();
    $recent = q("select b.reference, b.status::text as status, b.channel::text as channel, b.pax_count, b.total_centavos, b.hold_expires_at,
                        b.cancel_type, b.reschedule_count, t.departure_at, t.status::text as trip_status, o.name as origin, d.name as destination,
                        coalesce(nullif(p.full_name, ''), (select full_name from app.booking_passengers bp where bp.booking_id = b.id order by id limit 1)) as customer,
                        app.booking_net_paid(b.id) as net_paid,
                        exists (select 1 from app.booking_passengers bp where bp.booking_id = b.id and bp.boarding_status = 'boarded') as any_boarded
                 from app.bookings b join app.trips t on t.id = b.trip_id join app.routes r on r.id = t.route_id
                 join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
                 left join app.profiles p on p.id = b.user_id
                 order by b.created_at desc limit 8")->fetchAll();
    $week = q("select to_char(departure_at at time zone 'Asia/Manila', 'YYYY-MM-DD') as day,
                      sum(seats_taken)::int as taken, sum(capacity)::int as capacity
               from app.trip_availability
               where status <> 'cancelled' and departure_at >= ?::timestamptz and departure_at < ?::timestamptz + interval '7 days'
               group by 1 order by 1", [$d0, $d0])->fetchAll();

    admin_view('dashboard', 'Dashboard', 'grid-1x2', compact('user', 'm', 'today', 'recent', 'week'));
}

// ---------------------------------------------------------------- bookings

function admin_bookings(): void
{
    $user = require_staff();
    $q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $status = in_array($_GET['status'] ?? '', ['held', 'confirmed', 'cancelled', 'expired'], true) ? $_GET['status'] : '';
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    $rows = q("select b.reference, b.status::text as status, b.channel::text as channel, b.pax_count, b.total_centavos, b.hold_expires_at,
                      b.cancel_type, b.reschedule_count, b.created_at, t.departure_at, t.status::text as trip_status,
                      o.name as origin, d.name as destination, u.email,
                      coalesce(nullif(p.full_name, ''), (select full_name from app.booking_passengers bp where bp.booking_id = b.id order by id limit 1)) as customer,
                      app.booking_net_paid(b.id) as net_paid,
                      exists (select 1 from app.booking_passengers bp where bp.booking_id = b.id and bp.boarding_status = 'boarded') as any_boarded
               from app.bookings b join app.trips t on t.id = b.trip_id join app.routes r on r.id = t.route_id
               join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
               left join app.profiles p on p.id = b.user_id left join auth.users u on u.id = b.user_id
               where (?::text = '' or b.reference ilike ? or p.full_name ilike ? or u.email ilike ?
                      or exists (select 1 from app.booking_passengers bp where bp.booking_id = b.id and bp.full_name ilike ?))
                 and (?::text = '' or b.status::text = ?)
               order by b.created_at desc limit 51 offset ?",
        [$q, $like, $like, $like, $like, $status, $status, ($page - 1) * 50])->fetchAll();
    $hasNext = count($rows) > 50;
    $counts = q("select status::text, count(*) from app.bookings group by 1")->fetchAll(PDO::FETCH_KEY_PAIR);
    admin_view('bookings', 'Bookings', 'ticket-perforated', [
        'user' => $user, 'rows' => array_slice($rows, 0, 50), 'q' => $q, 'status' => $status, 'page' => $page, 'hasNext' => $hasNext, 'counts' => $counts,
    ]);
}

function admin_booking(string $ref): void
{
    $user = require_staff();
    $b = q("select b.*, b.status::text as status, b.channel::text as channel, t.departure_at, t.arrival_at, t.status::text as trip_status,
                   t.id as trip_id, o.name as origin, d.name as destination, bt.name as boat_name, p.full_name as account_name, u.email,
                   p.mobile as account_mobile, app.booking_net_paid(b.id) as net_paid,
                   exists (select 1 from app.booking_passengers bp where bp.booking_id = b.id and bp.boarding_status = 'boarded') as any_boarded
            from app.bookings b join app.trips t on t.id = b.trip_id join app.routes r on r.id = t.route_id
            join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
            join app.boats bt on bt.id = t.boat_id
            left join app.profiles p on p.id = b.user_id left join auth.users u on u.id = b.user_id
            where b.reference = ?", [$ref])->fetch();
    if (!$b) {
        render_error(404, 'Booking not found', 'Check the reference.');
        return;
    }
    $policy = q("select key, value from app.settings where key in ('cancel_cutoff_hours', 'cancel_fee_percent')")->fetchAll(PDO::FETCH_KEY_PAIR);
    admin_view('booking', $ref, 'ticket-perforated', [
        'user' => $user, 'b' => $b, 'view' => booking_view($b, $policy),
        'passengers' => q('select bp.*, bp.boarding_status::text as boarding_status, ft.label as fare_label from app.booking_passengers bp
                           join app.fare_types ft on ft.code = bp.fare_type where bp.booking_id = ? order by bp.id', [$b['id']])->fetchAll(),
        'payments' => q('select *, status::text as status from app.payments where booking_id = ? order by id', [$b['id']])->fetchAll(),
        'refunds' => q('select r.*, r.status::text as status from app.refunds r join app.payments p on p.id = r.payment_id where p.booking_id = ? order by r.id', [$b['id']])->fetchAll(),
        'history' => q("select a.action, a.created_at, a.before ->> 'status' as before_status, a.after ->> 'status' as after_status, p.full_name as actor
                        from app.audit_logs a left join app.profiles p on p.id = a.actor_id
                        where a.table_name = 'bookings' and a.row_id = ? order by a.id", [(string) $b['id']])->fetchAll(),
    ]);
}

function admin_booking_cancel(): void
{
    $user = require_staff();
    $ref = strtoupper(input('reference'));
    admin_try(function () use ($user, $ref) {
        $id = q('select id from app.bookings where reference = ?', [$ref])->fetchColumn();
        if (!$id) throw new UserError('Booking not found.');
        $refund = (int) q('select app.cancel_booking(?, ?, ?, ?)', [$id, $user['id'], input('reason') ?: 'Cancelled by staff', empty($_POST['full_refund']) ? 'f' : 't'])->fetchColumn();
        return "Booking {$ref} cancelled." . ($refund > 0 ? ' Refund ' . money($refund) . ' queued.' : '');
    }, '', '/admin/bookings/' . $ref);
}

// ---------------------------------------------------------------- trips and check-in

function admin_trips(): void
{
    $user = require_staff();
    [$day, $d0, $d1] = day_range((string) ($_GET['date'] ?? ''));
    $trips = q('select * from app.trip_availability where departure_at >= ?::timestamptz and departure_at < ?::timestamptz order by departure_at', [$d0, $d1])->fetchAll();
    admin_view('trips', 'Trips & Check-in', 'qr-code-scan', [
        'user' => $user, 'day' => $day, 'trips' => $trips,
        'routes' => q("select r.id, o.name || ' → ' || d.name as name, r.duration_minutes from app.routes r join app.ports o on o.id = r.origin_port_id
                       join app.ports d on d.id = r.destination_port_id where r.is_active order by 2")->fetchAll(),
        'boats' => q("select id, name, passenger_capacity from app.boats where status = 'active' order by name")->fetchAll(),
    ]);
}

function admin_trip_new(): void
{
    $user = require_staff(['admin']);
    $date = input('date');
    admin_try(function () use ($user, $date) {
        $route = q('select duration_minutes, base_fare_centavos from app.routes where id = ? and is_active', [(int) input('route_id')])->fetch();
        $boat = q("select passenger_capacity from app.boats where id = ? and status = 'active'", [(int) input('boat_id')])->fetch();
        $dep = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . input('time'), new DateTimeZone('Asia/Manila'));
        if (!$route || !$boat || !$dep) throw new UserError('Pick a route, a boat, a date and a time.');
        if ($dep <= new DateTimeImmutable()) throw new UserError('Pick a time in the future.');
        try {
            tx(fn() => q('insert into app.trips (route_id, boat_id, departure_at, arrival_at, capacity, fare_centavos) values (?, ?, ?::timestamptz, ?::timestamptz, ?, ?)', [
                (int) input('route_id'), (int) input('boat_id'), $dep->format(DATE_ATOM),
                $dep->modify("+{$route['duration_minutes']} minutes")->format(DATE_ATOM), $boat['passenger_capacity'], $route['base_fare_centavos'],
            ]), $user['id']);
        } catch (PDOException $e) {
            if ($e->getCode() === '23P01') throw new UserError(error_message('BOAT_BUSY'));
            throw $e;
        }
    }, 'Trip added.', '/admin/trips?date=' . urlencode($date));
}

function admin_trip(string $id, array $errors = [], array $old = []): void
{
    $user = require_staff();
    $trip = q('select ta.*, b.amenities from app.trip_availability ta join app.boats b on b.id = ta.boat_id where ta.id = ?', [(int) $id])->fetch();
    if (!$trip) {
        render_error(404, 'Trip not found', 'This trip does not exist.');
        return;
    }
    $manifest = q("select bp.id, bp.full_name, bp.birthdate, bp.sex, bp.nationality, bp.fare_type, bp.id_number, bp.mobile,
                          bp.emergency_name, bp.emergency_mobile, bp.boarding_status::text as boarding_status, bp.checked_in_at,
                          b.reference, b.channel::text as channel, ft.label as fare_label
                   from app.booking_passengers bp join app.bookings b on b.id = bp.booking_id join app.fare_types ft on ft.code = bp.fare_type
                   where b.trip_id = ? and b.status = 'confirmed' order by b.reference, bp.id", [(int) $id])->fetchAll();
    $scanReview = $_SESSION['boarding_scans'][(int) $id] ?? null;
    $scanTicket = null;
    if ($scanReview && $scanReview['actor_id'] === $user['id'] && $scanReview['expires_at'] >= time()) {
        try {
            $scanTicket = load_boarding_ticket($scanReview['reference'], (int) $id);
            if ($scanTicket['due'] !== $scanReview['due']) throw new UserError('The fare balance changed. Scan the ticket again.');
        } catch (UserError $e) {
            unset($_SESSION['boarding_scans'][(int) $id]);
            $scanTicket = $scanReview = null;
            flash('error', $e->getMessage());
        }
    } else {
        unset($_SESSION['boarding_scans'][(int) $id]);
        $scanReview = null;
    }
    admin_view('trip', ph_time($trip['departure_at'], 'M j · g:i A') . ' trip', 'qr-code-scan', [
        'user' => $user, 'trip' => $trip, 'manifest' => $manifest, 'errors' => $errors, 'old' => $old,
        'scanTicket' => $scanTicket, 'scanReview' => $scanReview,
        'collected' => (int) q("select coalesce(sum(app.booking_net_paid(id)), 0) from app.bookings where trip_id = ? and status = 'confirmed'", [(int) $id])->fetchColumn(),
        'boats' => q("select id, name, passenger_capacity from app.boats where status = 'active' order by name")->fetchAll(),
        'fares' => q('select code, label, discount_percent, requires_id, min_age, max_age from app.fare_types where is_active order by sort_order')->fetchAll(),
        'key' => $old['key'] ?? uuid4(),
    ], $errors ? 422 : 200);
}

function admin_trip_action(string $id): void
{
    $user = require_staff();
    $tripId = (int) $id;
    $back = "/admin/trips/{$tripId}";
    $action = input('action');

    if ($action === 'scan') {
        unset($_SESSION['boarding_scans'][$tripId]);
        try {
            $ref = strtoupper(input('reference'));
            if (!preg_match('/^SC-[A-Z0-9]{6}$/', $ref)) throw new UserError('Scan the QR or type a reference like SC-7K3PQ9.');
            create_boarding_review(load_boarding_ticket($ref, $tripId), $tripId, $user['id']);
        } catch (UserError|PDOException $e) {
            flash('error', db_fail_message($e));
        }
        redirect($back . '#scan-review');
    }

    if ($action === 'walkin') {
        $trip = q('select * from app.trips where id = ?', [$tripId])->fetch();
        if (!$trip) redirect('/admin/trips');
        [$list, $errors, $old] = collect_passengers($trip, false);
        if (!$errors) {
            try {
                $bid = (int) q("select app.book_seats(null, ?, ?, ?::jsonb, 'counter', ?)", [$user['id'], $tripId, json_encode($list), $old['key']])->fetchColumn();
                $ref = q('select reference from app.bookings where id = ?', [$bid])->fetchColumn();
                flash('success', "Walk-in reserved: {$ref}. Give the passenger their QR ticket for the collector to scan.");
                redirect('/admin/bookings/' . $ref);
            } catch (PDOException $e) {
                $errors['form'] = db_fail_message($e);
            }
        }
        flash('error', $errors['form'] ?? 'Check the passenger details.');
        admin_trip($id, $errors, $old + ['walkin' => true]);
        return;
    }

    admin_try(function () use ($action, $tripId, $user) {
        return match ($action) {
            'collect' => confirm_boarding_review($tripId, $user['id']),
            'board' => q('select app.start_boarding(?, ?)', [$tripId, $user['id']]) ? 'Boarding started.' : '',
            'depart' => 'Trip departed. ' . (int) q('select app.mark_departed(?, ?)', [$tripId, $user['id']])->fetchColumn() . ' no-show(s) recorded.',
            'arrive' => tx(fn() => q("update app.trips set status = 'arrived' where id = ? and status = 'departed'", [$tripId])->rowCount(), $user['id'])
                ? 'Trip arrived.' : throw new UserError('Only a departed trip can arrive.'),
            'cancel' => 'Trip cancelled. ' . (int) q('select app.cancel_trip(?, ?, ?)', [$tripId, $user['id'], input('reason')])->fetchColumn() . ' booking(s) refunded and notified.',
            'delay' => (function () use ($tripId, $user) {
                $dep = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', input('departure'), new DateTimeZone('Asia/Manila'));
                if (!$dep) throw new UserError('Pick the new departure time.');
                $n = (int) q('select app.delay_trip(?, ?::timestamptz, ?)', [$tripId, $dep->format(DATE_ATOM), $user['id']])->fetchColumn();
                return "Trip moved to " . $dep->format('M j, g:i A') . ". {$n} booking(s) notified.";
            })(),
            'boat' => q('select app.change_trip_boat(?, ?, ?)', [$tripId, (int) input('boat_id'), $user['id']]) ? 'Boat changed.' : '',
            default => throw new UserError('Unknown action.'),
        };
    }, 'Done.', $back);
}

// ---------------------------------------------------------------- boats, routes, schedules

/**
 * Saves an uploaded boat photo in Supabase Storage (public bucket "boat-photos") and returns its public URL.
 * Vercel keeps no uploaded files, so photos live in Storage. The browser shrinks photos before sending them.
 */
function upload_boat_photo(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new UserError('The photo did not upload. Try a smaller picture.');
    if ($file['size'] > 4 * 1024 * 1024) throw new UserError('Use a photo under 4 MB.');
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (@getimagesize($file['tmp_name']) ?: [])['mime'] ?? '';  // reads the file itself, not the browser's claim
    if (!isset($types[$mime])) throw new UserError('Use a JPG, PNG or WebP photo.');
    $base = rtrim((string) env('SUPABASE_URL'), '/');
    $key = env('SUPABASE_SERVICE_ROLE_KEY');
    if ($base === '' || !$key) throw new UserError('Photo upload is not set up yet (SUPABASE_SERVICE_ROLE_KEY is missing).');

    $send = function (string $path, string $body, string $type, array $extra = []) use ($base, $key): array {
        $headers = ['apikey: ' . $key, 'Content-Type: ' . $type, ...$extra];
        if (str_starts_with($key, 'eyJ')) $headers[] = 'Authorization: Bearer ' . $key;  // legacy JWT keys only
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
        $raw = (string) curl_exec($ch);
        return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $raw];
    };
    $name = 'boat-' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    $upload = fn() => $send("/storage/v1/object/boat-photos/{$name}", (string) file_get_contents($file['tmp_name']), $mime,
        ['Cache-Control: max-age=31536000']);  // random name, so it can be cached for a year
    [$status, $raw] = $upload();
    if ($status !== 200 && str_contains($raw, 'Bucket not found')) {
        $send('/storage/v1/bucket', json_encode(['id' => 'boat-photos', 'name' => 'boat-photos', 'public' => true,
            'file_size_limit' => 5 * 1024 * 1024, 'allowed_mime_types' => array_keys($types)]), 'application/json');
        [$status, $raw] = $upload();
    }
    if ($status !== 200) {
        error_log("Boat photo upload failed ({$status}): {$raw}");
        throw new UserError('Could not save the photo. Try again.');
    }
    return "{$base}/storage/v1/object/public/boat-photos/{$name}";
}

function boat_photos(): array
{
    return array_map('basename', glob(ROOT . '/public/img/boat-*.webp') ?: []);
}

function admin_boats(): void
{
    $user = require_staff(['admin']);
    $boats = q("select b.*, b.status::text as status,
                       (select count(*) from app.schedules s where s.boat_id = b.id and s.is_active) as schedules,
                       (select count(*) from app.trips t where t.boat_id = b.id and t.status = 'scheduled' and t.departure_at > now()) as upcoming
                from app.boats b order by b.status, b.name")->fetchAll();
    admin_view('boats', 'Boats', 'life-preserver', ['user' => $user, 'boats' => $boats, 'photos' => boat_photos()]);
}

function admin_boat_save(): void
{
    $user = require_staff(['admin']);
    admin_try(function () use ($user) {
        $id = (int) input('id');
        $name = input('name');
        $type = input('type');
        $reg = strtoupper(input('marina_reg_no'));
        $cap = (int) input('passenger_capacity');
        $status = input('status', 'active');
        $photo = input('photo_path');
        $amen = array_values(array_intersect(array_keys(AMENITIES), is_array($_POST['amenities'] ?? null) ? $_POST['amenities'] : []));
        if (mb_strlen($name) < 3 || !isset(BOAT_TYPES[$type]) || $reg === '' || $cap < 1 || $cap > 2000
            || !in_array($status, ['active', 'maintenance', 'retired'], true)) throw new UserError('Fill in name, type, MARINA number and a seat count.');
        $current = $id ? (string) q('select photo_path from app.boats where id = ?', [$id])->fetchColumn() : '';
        if (($_FILES['photo_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photo = upload_boat_photo($_FILES['photo_file']);  // an uploaded photo wins over the list
        } elseif ($photo !== '' && $photo !== $current && !in_array($photo, boat_photos(), true)) {
            throw new UserError('Pick a photo from the list.');
        }
        $params = [$name, $type, $reg, $cap, $status, $photo ?: null, pg_text_array($amen)];
        tx(fn() => $id
            ? q('update app.boats set name = ?, type = ?, marina_reg_no = ?, passenger_capacity = ?, status = ?::app.boat_status, photo_path = ?, amenities = ?::text[] where id = ?', [...$params, $id])
            : q('insert into app.boats (name, type, marina_reg_no, passenger_capacity, status, photo_path, amenities) values (?, ?, ?, ?, ?::app.boat_status, ?, ?::text[])', $params), $user['id']);
        return $id ? "{$name} saved." : "{$name} added to the fleet.";
    }, '', '/admin/boats');
}

function admin_routes(): void
{
    $user = require_staff(['admin']);
    admin_view('routes', 'Routes & Ports', 'signpost-split', [
        'user' => $user,
        'routes' => q("select r.*, o.name as origin, d.name as destination, v.name as via,
                              (select count(*) from app.schedules s where s.route_id = r.id and s.is_active) as schedules
                       from app.routes r join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
                       left join app.ports v on v.id = r.via_port_id order by o.name, d.name")->fetchAll(),
        'ports' => q('select p.*, (select count(*) from app.routes r where r.origin_port_id = p.id or r.destination_port_id = p.id) as routes
                      from app.ports p order by p.name')->fetchAll(),
    ]);
}

function admin_route_save(): void
{
    $user = require_staff(['admin']);
    admin_try(function () use ($user) {
        $id = (int) input('id');
        $o = (int) input('origin_port_id');
        $d = (int) input('destination_port_id');
        $v = (int) input('via_port_id') ?: null;
        $min = (int) input('duration_minutes');
        $fare = (int) round(((float) input('fare')) * 100);
        $active = empty($_POST['is_active']) ? 'f' : 't';
        if (!$o || !$d || $o === $d || $min < 10 || $min > 1440 || $fare < 0 || $v === $o || $v === $d) throw new UserError('Pick two different ports, a duration (10+ minutes) and a fare.');
        tx(fn() => $id
            ? q('update app.routes set origin_port_id = ?, destination_port_id = ?, via_port_id = ?, duration_minutes = ?, base_fare_centavos = ?, is_active = ? where id = ?', [$o, $d, $v, $min, $fare, $active, $id])
            : q('insert into app.routes (origin_port_id, destination_port_id, via_port_id, duration_minutes, base_fare_centavos, is_active) values (?, ?, ?, ?, ?, ?)', [$o, $d, $v, $min, $fare, $active]), $user['id']);
        return $id ? 'Route saved. New trips use the new fare; booked fares stay.' : 'Route added.';
    }, '', '/admin/routes');
}

function admin_port_save(): void
{
    $user = require_staff(['admin']);
    admin_try(function () use ($user) {
        $id = (int) input('id');
        $name = input('name');
        $island = input('island');
        $active = empty($_POST['is_active']) ? 'f' : 't';
        if (mb_strlen($name) < 2 || mb_strlen($island) < 2) throw new UserError('Enter the port name and island.');
        tx(fn() => $id
            ? q('update app.ports set name = ?, island = ?, is_active = ? where id = ?', [$name, $island, $active, $id])
            : q('insert into app.ports (name, island, is_active) values (?, ?, ?)', [$name, $island, $active]), $user['id']);
        return $id ? 'Port saved.' : 'Port added.';
    }, '', '/admin/routes');
}

function admin_schedules(): void
{
    $user = require_staff(['admin']);
    admin_view('schedules', 'Schedules', 'clock', [
        'user' => $user,
        'schedules' => q("select s.*, o.name as origin, d.name as destination, b.name as boat_name, r.duration_minutes,
                                 (select count(*) from app.trips t where t.schedule_id = s.id and t.departure_at > now()) as upcoming
                          from app.schedules s join app.routes r on r.id = s.route_id join app.ports o on o.id = r.origin_port_id
                          join app.ports d on d.id = r.destination_port_id join app.boats b on b.id = s.boat_id
                          order by s.departure_time, o.name")->fetchAll(),
        'routes' => q("select r.id, o.name || ' → ' || d.name as name from app.routes r join app.ports o on o.id = r.origin_port_id
                       join app.ports d on d.id = r.destination_port_id where r.is_active order by 2")->fetchAll(),
        'boats' => q("select id, name from app.boats where status = 'active' order by name")->fetchAll(),
    ]);
}

function admin_schedule_save(): void
{
    $user = require_staff(['admin']);
    admin_try(function () use ($user) {
        if (input('toggle') !== '') {
            tx(fn() => q('update app.schedules set is_active = not is_active where id = ?', [(int) input('toggle')]), $user['id']);
            return 'Schedule updated. Trips already created stay until you cancel them.';
        }
        $days = array_values(array_intersect(['0', '1', '2', '3', '4', '5', '6'], is_array($_POST['days'] ?? null) ? $_POST['days'] : []));
        $time = input('departure_time');
        $from = input('valid_from') ?: date('Y-m-d');
        $to = input('valid_to') ?: null;
        if (!$days || !preg_match('/^\d{2}:\d{2}$/', $time) || !(int) input('route_id') || !(int) input('boat_id')) throw new UserError('Pick a route, a boat, a time and at least one day.');
        $n = tx(function () use ($days, $time, $from, $to) {
            q('insert into app.schedules (route_id, boat_id, departure_time, days_of_week, valid_from, valid_to) values (?, ?, ?::time, ?::smallint[], ?::date, ?::date)',
                [(int) input('route_id'), (int) input('boat_id'), $time, '{' . implode(',', $days) . '}', $from, $to]);
            return (int) q('select app.generate_trips(30)')->fetchColumn();
        }, $user['id']);
        return "Schedule added. {$n} trip(s) created for the next 30 days.";
    }, '', '/admin/schedules');
}

function admin_schedules_generate(): void
{
    $user = require_staff(['admin']);
    admin_try(fn() => 'Done. ' . (int) tx(fn() => q('select app.generate_trips(30)')->fetchColumn(), $user['id']) . ' new trip(s) created.',
        '', '/admin/schedules');
}

// ---------------------------------------------------------------- refunds and reports

/** Sends a pending refund (button on the admin booking page). */
function admin_refund_process(): void
{
    $user = require_staff(['admin']);
    $back = '/admin/bookings/' . (preg_match('/^SC-[A-Z0-9]{6}$/', input('reference')) ? input('reference') : '');
    admin_try(function () use ($user) {
        return tx(function () use ($user) {
            $r = q("select r.id, r.amount_centavos, r.reason, r.status::text as status, p.provider, p.provider_ref
                    from app.refunds r join app.payments p on p.id = r.payment_id where r.id = ? for update of r", [(int) input('id')])->fetch();
            if (!$r || $r['status'] !== 'pending') throw new UserError('This refund was already handled.');
            if ($r['provider'] === 'cash') {
                q("update app.refunds set status = 'done', processed_by = ?, processed_at = now() where id = ?", [$user['id'], $r['id']]);
                return 'Marked as paid back in cash.';
            }
            if (!paymongo_enabled() || !$r['provider_ref']) throw new UserError('PayMongo is not set up, so this refund must be sent by hand.');
            $res = paymongo('POST', 'refunds', ['data' => ['attributes' => [
                'amount' => (int) $r['amount_centavos'], 'payment_id' => $r['provider_ref'],
                'reason' => 'requested_by_customer', 'notes' => mb_substr($r['reason'], 0, 255),
            ]]]);
            $done = ($res['data']['attributes']['status'] ?? '') === 'succeeded';
            q('update app.refunds set status = ?::app.refund_status, provider_ref = ?, processed_by = ?, processed_at = now() where id = ?',
                [$done ? 'done' : 'processing', $res['data']['id'] ?? null, $user['id'], $r['id']]);
            return $done ? 'Refund sent through PayMongo.' : 'Refund sent. PayMongo is processing it.';
        }, $user['id']);
    }, '', $back);
}

function report_range(): array
{
    $tz = new DateTimeZone('Asia/Manila');
    $to = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($_GET['to'] ?? ''), $tz) ?: new DateTimeImmutable('today', $tz);
    $from = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($_GET['from'] ?? ''), $tz) ?: $to->modify('-29 days');
    if ($from > $to) [$from, $to] = [$to, $from];
    return [$from, $to, $from->format(DATE_ATOM), $to->modify('+1 day')->format(DATE_ATOM)];
}

function report_data(string $a, string $b): array
{
    $byRoute = q("select o.name || ' → ' || d.name as route, count(distinct t.id) as trips,
                         (select coalesce(sum(t2.capacity), 0) from app.trips t2 where t2.route_id = r.id and t2.status <> 'cancelled'
                            and t2.departure_at >= ?::timestamptz and t2.departure_at < ?::timestamptz) as capacity,
                         coalesce(sum(bk.pax_count) filter (where bk.status = 'confirmed'), 0) as passengers,
                         coalesce(sum(app.booking_net_paid(bk.id)) filter (where bk.status = 'confirmed'), 0) as revenue
                  from app.routes r join app.ports o on o.id = r.origin_port_id join app.ports d on d.id = r.destination_port_id
                  join app.trips t on t.route_id = r.id and t.status <> 'cancelled' and t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz
                  left join app.bookings bk on bk.trip_id = t.id
                  group by r.id, o.name, d.name order by revenue desc", [$a, $b, $a, $b])->fetchAll();
    $byDay = q("select to_char(t.departure_at at time zone 'Asia/Manila', 'YYYY-MM-DD') as day,
                       coalesce(sum(bk.pax_count), 0) as passengers, coalesce(sum(app.booking_net_paid(bk.id)), 0) as revenue
                from app.trips t join app.bookings bk on bk.trip_id = t.id and bk.status = 'confirmed'
                where t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz group by 1 order by 1", [$a, $b])->fetchAll();
    $byFare = q("select ft.code, ft.label, count(*) as passengers, coalesce(sum(t.fare_centavos - bp.fare_centavos), 0) as discount
                 from app.booking_passengers bp join app.bookings bk on bk.id = bp.booking_id and bk.status = 'confirmed'
                 join app.trips t on t.id = bk.trip_id join app.fare_types ft on ft.code = bp.fare_type
                 where t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz group by ft.code, ft.label, ft.sort_order order by ft.sort_order", [$a, $b])->fetchAll();
    $totals = q("select coalesce(sum(app.booking_net_paid(bk.id)) filter (where bk.status = 'confirmed'), 0) as revenue,
                        count(*) filter (where bk.status = 'confirmed') as bookings,
                        coalesce(sum(bk.pax_count) filter (where bk.status = 'confirmed'), 0) as passengers,
                        count(*) filter (where bk.status = 'cancelled') as cancelled,
                        count(*) filter (where bk.status = 'confirmed' and bk.channel = 'online') as online,
                        count(*) filter (where bk.status = 'confirmed' and bk.channel = 'counter') as counter
                 from app.bookings bk join app.trips t on t.id = bk.trip_id
                 where t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz", [$a, $b])->fetch();
    $totals['refunds'] = (int) q("select coalesce(sum(amount_centavos), 0) from app.refunds where status <> 'failed'
                                  and created_at >= ?::timestamptz and created_at < ?::timestamptz", [$a, $b])->fetchColumn();
    return compact('byRoute', 'byDay', 'byFare', 'totals');
}

function admin_reports(): void
{
    $user = require_staff(['admin']);
    [$from, $to, $a, $b] = report_range();
    admin_view('reports', 'Reports', 'bar-chart-line', ['user' => $user, 'from' => $from, 'to' => $to] + report_data($a, $b));
}

function admin_reports_csv(): void
{
    require_staff(['admin']);
    [$from, $to, $a, $b] = report_range();
    $r = report_data($a, $b);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sakaycaluya-report-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");  // BOM so Excel reads ₱ and → correctly
    $row = fn(array $cells) => fputcsv($out, $cells, ',', '"', '');
    $row(['Route', 'Trips', 'Seats', 'Passengers', 'Occupancy %', 'Revenue (PHP)']);
    foreach ($r['byRoute'] as $x) {
        $row([$x['route'], $x['trips'], $x['capacity'], $x['passengers'],
            $x['capacity'] ? round($x['passengers'] / $x['capacity'] * 100, 1) : 0, number_format($x['revenue'] / 100, 2, '.', '')]);
    }
    $row([]);
    $row(['Day', 'Passengers', 'Revenue (PHP)']);
    foreach ($r['byDay'] as $x) $row([$x['day'], $x['passengers'], number_format($x['revenue'] / 100, 2, '.', '')]);
    $row([]);
    $row(['Fare type', 'Passengers', 'Discount given (PHP)']);
    foreach ($r['byFare'] as $x) $row([$x['label'], $x['passengers'], number_format($x['discount'] / 100, 2, '.', '')]);
    fclose($out);
}

// ---------------------------------------------------------------- people

function admin_passengers(): void
{
    $user = require_staff(['admin']);
    $q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $role = in_array($_GET['role'] ?? '', ['passenger', 'staff', 'admin'], true) ? $_GET['role'] : '';
    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    admin_view('passengers', 'Passengers', 'people', [
        'user' => $user, 'q' => $q, 'role' => $role,
        'counts' => q('select role::text, count(*) from app.profiles group by 1')->fetchAll(PDO::FETCH_KEY_PAIR),
        'rows' => q("select p.id, p.full_name, p.mobile, p.role::text as role, p.is_active, p.created_at, u.email, u.email_confirmed_at,
                            (select count(*) from app.bookings b where b.user_id = p.id and b.status = 'confirmed') as trips,
                            (select max(b.created_at) from app.bookings b where b.user_id = p.id) as last_booking
                     from app.profiles p join auth.users u on u.id = p.id
                     where (?::text = '' or p.full_name ilike ? or u.email ilike ? or p.mobile ilike ?) and (?::text = '' or p.role::text = ?)
                     order by p.created_at desc limit 200", [$q, $like, $like, $like, $role, $role])->fetchAll(),
    ]);
}

function admin_passenger_save(): void
{
    $user = require_staff(['admin']);
    admin_try(function () use ($user) {
        $id = input('id');
        if ($id === $user['id']) throw new UserError('You cannot change your own role or lock yourself out.');
        $role = input('role');
        if (!in_array($role, ['passenger', 'staff', 'admin'], true)) throw new UserError('Pick a role.');
        $n = tx(fn() => q('update app.profiles set role = ?::app.user_role, is_active = ? where id = ?::uuid',
            [$role, empty($_POST['is_active']) ? 'f' : 't', $id])->rowCount(), $user['id']);
        if (!$n) throw new UserError('Account not found.');
        return 'Account updated.';
    }, '', '/admin/passengers');
}

function admin_messages(): void
{
    $user = require_staff(['admin']);
    $status = in_array($_GET['status'] ?? '', ['new', 'read', 'closed'], true) ? $_GET['status'] : 'new';
    admin_view('messages', 'Messages', 'chat-dots', [
        'user' => $user, 'status' => $status,
        'counts' => q('select status, count(*) from app.contact_messages group by 1')->fetchAll(PDO::FETCH_KEY_PAIR),
        'rows' => q('select * from app.contact_messages where status = ? order by created_at desc limit 200', [$status])->fetchAll(),
    ]);
}

function admin_message_save(): void
{
    require_staff(['admin']);
    $status = input('status');
    admin_try(function () use ($status) {
        if (!in_array($status, ['new', 'read', 'closed'], true)) throw new UserError('Pick a status.');
        q('update app.contact_messages set status = ? where id = ?', [$status, (int) input('id')]);
        return 'Message moved to ' . ucfirst($status) . '.';
    }, '', '/admin/messages');
}

