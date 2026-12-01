<?php
declare(strict_types=1);

require ROOT . '/src/handlers/public.php';
require ROOT . '/src/handlers/auth.php';
require ROOT . '/src/handlers/passenger.php';
require ROOT . '/src/handlers/admin.php';

$routes = [
    // public site
    'GET /'                          => 'page_home',
    'GET /schedules'                 => 'page_schedules',
    'GET /fleet'                     => 'page_fleet',
    'GET /about'                     => 'page_about',
    'GET /contact'                   => 'page_contact',
    'POST /contact'                  => 'contact_submit',

    // accounts
    'GET /login'                     => 'login_form',
    'POST /login'                    => 'login_submit',
    'GET /register'                  => 'register_form',
    'POST /register'                 => 'register_submit',
    'GET /verify'                    => 'verify_form',
    'POST /verify'                   => 'verify_submit',
    'POST /verify/resend'            => 'verify_resend',
    'GET /auth/confirm'              => 'confirm_form',
    'POST /auth/confirm'             => 'confirm_submit',
    'GET /forgot'                    => 'forgot_form',
    'POST /forgot'                   => 'forgot_submit',
    'GET /reset-password'            => 'reset_form',
    'POST /reset-password'           => 'reset_submit',
    'POST /logout'                   => 'logout',

    // passenger app
    'GET /me'                        => 'me_dashboard',
    'GET /me/book'                   => 'me_book',
    'GET /me/reservations'           => 'my_reservations',
    'POST /me/reservations/cancel'   => 'my_reservation_cancel',
    'GET /me/notifications'          => 'me_notifications',
    'POST /me/notifications/read'    => 'me_notifications_read',
    'GET /me/profile'                => 'me_profile',
    'POST /me/profile'               => 'me_profile_save',
    'POST /me/password'              => 'me_password_save',
    'GET /me/help'                   => 'me_help',
    'POST /me/help'                  => 'me_help_submit',

    // payments
    'POST /webhooks/paymongo'        => 'paymongo_webhook',

    // admin and staff
    'GET /admin/login'               => 'admin_login_form',
    'POST /admin/login'              => 'admin_login_submit',
    'GET /admin'                     => 'admin_dashboard',
    'GET /admin/bookings'            => 'admin_bookings',
    'POST /admin/bookings/cancel'    => 'admin_booking_cancel',
    'GET /admin/trips'               => 'admin_trips',
    'POST /admin/trips/new'          => 'admin_trip_new',
    'GET /admin/boats'               => 'admin_boats',
    'POST /admin/boats'              => 'admin_boat_save',
    'GET /admin/routes'              => 'admin_routes',
    'POST /admin/routes'             => 'admin_route_save',
    'POST /admin/ports'              => 'admin_port_save',
    'GET /admin/schedules'           => 'admin_schedules',
    'POST /admin/schedules'          => 'admin_schedule_save',
    'POST /admin/schedules/generate' => 'admin_schedules_generate',
    'POST /admin/refunds/process'    => 'admin_refund_process',
    'GET /admin/reports'             => 'admin_reports',
    'GET /admin/reports.csv'         => 'admin_reports_csv',
    'GET /admin/passengers'          => 'admin_passengers',
    'POST /admin/passengers'         => 'admin_passenger_save',
    'GET /admin/messages'            => 'admin_messages',
    'POST /admin/messages'           => 'admin_message_save',
];

// Routes with a parameter in the path. The capture is passed to the handler.
$dynamic = [
    ['GET',  '#^/me/book/(\d+)$#',                              'me_book_form'],
    ['POST', '#^/me/book/(\d+)$#',                              'me_book_submit'],
    ['GET',  '#^/me/reservations/(SC-[A-Z0-9]{6})$#',           'me_booking'],
    ['POST', '#^/me/reservations/(SC-[A-Z0-9]{6})/pay$#',       'me_pay'],
    ['POST', '#^/me/reservations/(SC-[A-Z0-9]{6})/check$#',     'me_pay_check'],
    ['GET',  '#^/me/reservations/(SC-[A-Z0-9]{6})/move$#',      'me_reschedule'],
    ['POST', '#^/me/reservations/(SC-[A-Z0-9]{6})/move$#',      'me_reschedule_submit'],
    ['GET',  '#^/admin/bookings/(SC-[A-Z0-9]{6})$#',            'admin_booking'],
    ['GET',  '#^/admin/trips/(\d+)$#',                          'admin_trip'],
    ['POST', '#^/admin/trips/(\d+)$#',                          'admin_trip_action'],
];

$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$path = path();$handler = $routes["{$method} {$path}"] ?? null;
$args = [];
if ($handler === null) {
    foreach ($dynamic as [$m, $pattern, $fn]) {
        if ($m === $method && preg_match($pattern, $path, $match)) {
            [$handler, $args] = [$fn, array_slice($match, 1)];
            break;
        }
    }
}

if ($handler === null) {
    render_error(404, 'Page not found', 'This page does not exist.');
    exit;
}
if ($method === 'POST' && $path !== '/webhooks/paymongo') {
    csrf_check();  // every form post; the webhook is checked by its signature instead
}
$handler(...$args);
