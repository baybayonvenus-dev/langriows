<?php
declare(strict_types=1);

/** Route photo for a destination port (public/img/route-<port>.webp). */
function route_photo(string $port): string
{
    $file = 'route-' . slug($port) . '.webp';
    return is_file(ROOT . '/public/img/' . $file) ? $file : 'route-caluya.webp';
}

function active_advisories(): array
{
    return try_db(fn() => q("select title, body, level from app.advisories
                             where starts_at <= now() and (ends_at is null or ends_at > now())
                             order by starts_at desc limit 3")->fetchAll(), []);
}

function page_home(): void
{
    $data = try_db(fn() => [
        'ports'  => q('select id, name from app.ports where is_active order by name')->fetchAll(),
        'routes' => q("select r.origin_port_id, r.destination_port_id, o.name as origin, d.name as destination,
                              v.name as via, r.duration_minutes, r.base_fare_centavos,
                              (select min(t.departure_at) from app.trips t
                               where t.route_id = r.id and t.status = 'scheduled' and t.departure_at > now()) as next_departure
                       from app.routes r
                       join app.ports o on o.id = r.origin_port_id
                       join app.ports d on d.id = r.destination_port_id
                       left join app.ports v on v.id = r.via_port_id
                       where r.is_active and o.name = 'Caluya'
                       order by r.base_fare_centavos desc, d.name
                       limit 6")->fetchAll(),
        'boats'  => q("select name, type, passenger_capacity, photo_path, amenities from app.boats
                       where status = 'active' order by passenger_capacity desc limit 3")->fetchAll(),
    ], ['ports' => [], 'routes' => [], 'boats' => []]);

    view('pages/home', ['title' => 'Book Boat Trips', 'advisories' => active_advisories()] + $data);
}

/** Search + trip list data, shared by the public Schedules page and the passenger Book tab. */
function schedule_data(): array
{
    $tz = new DateTimeZone('Asia/Manila');
    $today = new DateTimeImmutable('today', $tz);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($_GET['date'] ?? ''), $tz) ?: $today;
    if ($date < $today || $date > $today->modify('+60 days')) $date = $today;
    $from = filter_var($_GET['from'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $to = filter_var($_GET['to'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $pax = min(10, max(1, (int) ($_GET['pax'] ?? 1)));

    $stripStart = $date->modify('-3 days') < $today ? $today : $date->modify('-3 days');
    $stripEnd = $stripStart->modify('+7 days');
    $portFilter = '(?::bigint is null or %1$s.origin_port_id = ?::bigint) and (?::bigint is null or %1$s.destination_port_id = ?::bigint)';

    $data = try_db(fn() => [
        'ok'     => true,
        'ports'  => q('select id, name from app.ports where is_active order by name')->fetchAll(),
        'trips'  => q('select ta.*, b.amenities from app.trip_availability ta join app.boats b on b.id = ta.boat_id
                       where ta.departure_at >= ?::timestamptz and ta.departure_at < ?::timestamptz and ' . sprintf($portFilter, 'ta') . '
                       order by ta.departure_at',
            [$date->format(DATE_ATOM), $date->modify('+1 day')->format(DATE_ATOM), $from, $from, $to, $to])->fetchAll(),
        'counts' => q("select to_char(t.departure_at at time zone 'Asia/Manila', 'YYYY-MM-DD'), count(*)
                       from app.trips t join app.routes r on r.id = t.route_id
                       where t.status <> 'cancelled' and t.departure_at >= ?::timestamptz and t.departure_at < ?::timestamptz
                         and " . sprintf($portFilter, 'r') . '
                       group by 1',
            [$stripStart->format(DATE_ATOM), $stripEnd->format(DATE_ATOM), $from, $from, $to, $to])->fetchAll(PDO::FETCH_KEY_PAIR),
        'fares'  => q('select code, label, discount_percent, requires_id, min_age, max_age from app.fare_types where is_active order by sort_order')->fetchAll(),
        'settings' => q('select key, value from app.settings')->fetchAll(PDO::FETCH_KEY_PAIR),
    ], ['ok' => false, 'ports' => [], 'trips' => [], 'counts' => [], 'fares' => [], 'settings' => []]);
    $data['settings'] += ['online_cutoff_minutes' => 60, 'hold_minutes' => 15, 'cancel_cutoff_hours' => 24, 'cancel_fee_percent' => 10];

    return ['date' => $date, 'today' => $today, 'stripStart' => $stripStart, 'from' => $from, 'to' => $to, 'pax' => $pax] + $data;
}

function page_schedules(): void
{
    view('pages/schedules', ['title' => 'Boat Schedules', 'base' => '/schedules'] + schedule_data());
}

function page_fleet(): void
{
    $boats = try_db(fn() => q("select b.name, b.type, b.passenger_capacity, b.marina_reg_no, b.photo_path, b.amenities,
                                      (select count(*) from app.schedules s where s.boat_id = b.id and s.is_active) as daily_trips
                               from app.boats b where b.status = 'active'
                               order by b.type, b.passenger_capacity desc")->fetchAll(), []);
    view('pages/fleet', ['title' => 'Our Fleet', 'boats' => $boats]);
}

function page_about(): void
{
    $stats = try_db(fn() => q("select (select count(*) from app.routes where is_active) as routes,
                                      (select count(*) from app.boats where status = 'active') as boats,
                                      (select count(*) from app.trips where status = 'scheduled'
                                         and departure_at between now() and now() + interval '7 days') as trips_week,
                                      (select coalesce(sum(capacity), 0) from app.trips where status = 'scheduled'
                                         and departure_at between now() and now() + interval '7 days') as seats_week")->fetch(), null);
    view('pages/about', ['title' => 'About Us', 'stats' => $stats]);
}

const CONTACT_SUBJECTS = ['Booking help', 'Refund or cancellation', 'Schedules and fares', 'Group or charter trip', 'Other'];

function page_contact(array $errors = [], array $old = []): void
{
    $ports = try_db(fn() => q('select name, island from app.ports where is_active order by name')->fetchAll(), []);
    view('pages/contact', ['title' => 'Contact Us', 'ports' => $ports, 'errors' => $errors, 'old' => $old], 'public', $errors ? 422 : 200);
}

/** Validates and saves a contact message. Returns field errors (empty on success). */
function save_contact_message(array $in): array
{
    $errors = [];
    if (mb_strlen($in['name']) < 2 || mb_strlen($in['name']) > 100) $errors['name'] = 'Enter your name.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 254) $errors['email'] = 'Enter a valid email address.';
    if ($in['booking_ref'] !== '' && !preg_match('/^SC-[A-Z0-9]{6}$/', $in['booking_ref'])) $errors['booking_ref'] = 'A reference looks like SC-7K3PQ9.';
    if (!in_array($in['subject'], CONTACT_SUBJECTS, true)) $errors['subject'] = 'Pick a topic.';
    if (mb_strlen($in['message']) < 10 || mb_strlen($in['message']) > 3000) $errors['message'] = 'Write at least 10 characters.';
    if ($errors) return $errors;
    try {
        q('insert into app.contact_messages (name, email, booking_ref, subject, message) values (?, ?, ?, ?, ?)',
            [$in['name'], $in['email'], $in['booking_ref'] ?: null, $in['subject'], $in['message']]);
    } catch (PDOException $e) {
        error_log('Contact message not saved: ' . $e->getMessage());
        return ['form' => 'We could not send your message right now. Please call or email us instead.'];
    }
    return [];
}

function contact_input(): array
{
    $in = [];
    foreach (['name', 'email', 'booking_ref', 'subject', 'message', 'website'] as $k) $in[$k] = input($k);
    $in['booking_ref'] = strtoupper($in['booking_ref']);
    return $in;
}

function contact_submit(): void
{
    $in = contact_input();
    if ($in['website'] !== '') redirect('/contact');  // honeypot field: only bots fill it
    $errors = save_contact_message($in);
    if (!$errors) {
        flash('success', 'Message sent. We reply within 1 business day.');
        redirect('/contact');
    }
    page_contact($errors, $in);
}
