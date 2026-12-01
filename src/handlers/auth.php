<?php
declare(strict_types=1);

function login_form(array $errors = [], array $old = []): void
{
    if (!$errors && ($u = current_user())) redirect(in_array($u['role'], ['staff', 'admin'], true) ? '/admin' : safe_next($_GET['next'] ?? null));
    view('auth/login', [
        'title' => 'Log in',
        'errors' => $errors,
        'old' => $old,
        'next' => safe_next($old['next'] ?? $_GET['next'] ?? null),
    ], 'auth', $errors ? 422 : 200);
}

function login_submit(): void
{
    $email = mb_strtolower(input('email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $old = ['email' => $email, 'next' => safe_next($_POST['next'] ?? null)];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        login_form(['form' => 'Enter your email and password.'], $old);
        return;
    }
    [$userId, $error] = check_password($email, $password);
    if ($error === EMAIL_UNCONFIRMED) {
        $_SESSION['verify_email'] = $email;
        flash('info', $error);
        redirect('/verify');
    }
    if ($error) {
        login_form(['form' => $error], $old);
        return;
    }
    $profile = q('select is_active, role::text as role from app.profiles where id = ?', [$userId])->fetch();
    if (!$profile || !$profile['is_active']) {
        if (!$profile) error_log("Login: no profile row for auth user {$userId}");
        login_form(['form' => $profile ? 'This account is disabled. Please contact us.' : 'Your account is not set up yet. Please contact us.'], $old);
        return;
    }
    if ($profile['role'] !== 'passenger') {
        // The admin panel has its own session, so staff sign in there (and can stay signed in here as a passenger).
        login_form(['form' => 'This is a staff account. Sign in on the Port staff sign-in page below.'], $old);
        return;
    }
    log_in($userId);
    flash('success', 'Welcome back!');
    redirect($old['next']);
}

function register_form(array $errors = [], array $old = []): void
{
    if (!$errors && current_user()) redirect('/me');
    view('auth/register', ['title' => 'Create account', 'errors' => $errors, 'old' => $old], 'auth', $errors ? 422 : 200);
}

/** PH mobile to 09XXXXXXXXX, or null. */
function ph_mobile(string $raw): ?string
{
    $digits = preg_replace('/\D/', '', $raw);
    return match (true) {
        (bool) preg_match('/^09\d{9}$/', $digits) => $digits,
        (bool) preg_match('/^639\d{9}$/', $digits) => '0' . substr($digits, 2),
        default => null,
    };
}

function register_submit(): void
{
    $in = [];
    foreach (['full_name', 'email', 'mobile', 'password', 'password_confirm'] as $k) $in[$k] = input($k);
    $in['email'] = mb_strtolower($in['email']);
    $mobile = ph_mobile($in['mobile']);

    $errors = [];
    if (mb_strlen($in['full_name']) < 2 || mb_strlen($in['full_name']) > 100) $errors['full_name'] = 'Enter your full name.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if ($mobile === null) $errors['mobile'] = 'Use a PH mobile number, like 0917 123 4567.';
    if (strlen($in['password']) < 8 || strlen($in['password']) > 72) $errors['password'] = 'Use 8 to 72 characters.';
    elseif ($in['password'] !== $in['password_confirm']) $errors['password_confirm'] = 'Passwords do not match.';
    if (empty($_POST['consent'])) $errors['consent'] = 'Please agree so we can process your bookings.';

    $old = ['full_name' => $in['full_name'], 'email' => $in['email'], 'mobile' => $in['mobile']];
    if ($errors) {
        register_form($errors, $old);
        return;
    }

    $error = send_signup_code($in['email'], $in['password'], ['full_name' => $in['full_name'], 'mobile' => $mobile]);
    if ($error !== null && $error !== CODE_NOT_SENT) {
        register_form(['form' => $error], $old);
        return;
    }
    $_SESSION['verify_email'] = $in['email'];
    if ($error) flash('error', $error);
    redirect('/verify');
}

// ---------------------------------------------------------------- email verification code after sign-up
// Supabase makes the code (admin generate_link, which sends no email); our Gmail mailer sends it.

const CODE_NOT_SENT = 'Your account is saved, but the code email did not go out. Tap "send a new one" in a minute.';

/** Creates the account (when $password is given) or a fresh code, then emails the code. Returns an error message or null. */
function send_signup_code(string $email, ?string $password = null, array $data = []): ?string
{
    if (mail_throttled($email)) return 'Please wait a minute before asking for another code.';
    $body = ['type' => 'signup', 'email' => $email];
    if ($password !== null) $body += ['password' => $password, 'data' => $data];
    [$status, $res] = supabase_admin('admin/generate_link', $body);
    if ($status === 0) return AUTH_DOWN;
    $code = $res['error_code'] ?? '';
    if ($status >= 400 || empty($res['email_otp'])) {
        if (!in_array($code, ['weak_password', 'email_exists', 'user_already_exists'], true)) {
            error_log("generate_link signup failed ({$status}): " . json_encode($res));
        }
        return match (true) {
            $code === 'weak_password' => 'That password is too easy to guess. Mix letters and numbers.',
            in_array($code, ['email_exists', 'user_already_exists'], true) => 'This email is already registered. Log in instead.',
            default => 'We could not create your account. Please try again.',
        };
    }
    record_mail_sent($email);
    $sent = send_mail($email, "Your SakayCaluya code: {$res['email_otp']}", [
        'heading' => 'Confirm your email',
        'intro' => 'Enter this code on the SakayCaluya page to finish creating your account.',
        'code' => $res['email_otp'],
        'note' => 'The code expires soon. Never share it with anyone, including SakayCaluya staff. Did not sign up? Ignore this email.',
    ]);
    return $sent ? null : CODE_NOT_SENT;
}

function verify_form(string $error = ''): void
{
    $email = session_ok(false) ? ($_SESSION['verify_email'] ?? '') : '';
    if ($email === '') redirect('/register');
    view('auth/verify', ['title' => 'Enter your code', 'email' => $email, 'error' => $error], 'auth', $error ? 422 : 200);
}

function verify_submit(): void
{
    $email = $_SESSION['verify_email'] ?? '';
    $code = preg_replace('/\D/', '', input('code'));
    if ($email === '') redirect('/register');
    if (strlen($code) < 6 || strlen($code) > 10) {
        verify_form('Enter the full code from your email (6 to 10 digits).');
        return;
    }
    [$status, $res] = supabase_auth('verify', ['type' => 'email', 'email' => $email, 'token' => $code]);
    if ($status !== 200 || empty($res['user']['id'])) {
        verify_form(match (true) {
            $status === 0 => AUTH_DOWN,
            $status === 429 => 'Too many tries. Wait a few minutes, then try again.',
            default => 'That code is wrong or expired. Check it, or send a new one.',
        });
        return;
    }
    unset($_SESSION['verify_email']);
    log_in($res['user']['id']);
    flash('success', 'Email confirmed. Welcome aboard!');
    redirect('/me');
}

function verify_resend(): void
{
    $email = $_SESSION['verify_email'] ?? '';
    if ($email === '') redirect('/register');
    $error = send_signup_code($email);
    flash($error ? 'error' : 'success', $error ?? 'New code sent. Check your inbox.');
    redirect('/verify');
}

const CONFIRM_TYPES = ['email', 'signup', 'recovery'];

function confirm_form(string $error = ''): void
{
    $src = $_POST ?: $_GET;
    $type = in_array($src['type'] ?? '', CONFIRM_TYPES, true) ? $src['type'] : 'email';
    $hash = is_string($src['token_hash'] ?? null) ? $src['token_hash'] : '';
    // A button instead of auto-confirming: email scanners open links and would use up the token.
    view('auth/confirm', ['title' => 'Confirm', 'type' => $type, 'hash' => $hash, 'error' => $error], 'auth', $error ? 422 : 200);
}

function confirm_submit(): void
{
    $type = in_array($_POST['type'] ?? '', CONFIRM_TYPES, true) ? $_POST['type'] : 'email';
    $hash = input('token_hash');
    [$status, $res] = $hash !== '' ? supabase_auth('verify', ['type' => $type, 'token_hash' => $hash]) : [400, []];

    if ($status === 0) {
        confirm_form(AUTH_DOWN);
        return;
    }
    if ($status !== 200 || empty($res['user']['id'])) {
        confirm_form('This link has expired or was already used. Try again from the start.');
        return;
    }
    log_in($res['user']['id']);
    if ($type === 'recovery') {
        $_SESSION['reset_token'] = $res['access_token'] ?? '';
        $_SESSION['reset_until'] = time() + 900;
        redirect('/reset-password');
    }
    flash('success', 'Email confirmed. Welcome aboard!');
    redirect('/me');
}

function forgot_form(): void
{
    view('auth/forgot', ['title' => 'Forgot password'], 'auth');
}

function forgot_submit(): void
{
    $email = mb_strtolower(input('email'));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && !mail_throttled($email)) {
        // Supabase makes the link (no email from Supabase); our mailer sends it. Unknown emails get a 404 and no email.
        [$status, $res] = supabase_admin('admin/generate_link', ['type' => 'recovery', 'email' => $email]);
        if ($status === 0) {
            flash('error', AUTH_DOWN);
            redirect('/forgot');
        }
        if ($status === 200 && !empty($res['hashed_token'])) {
            record_mail_sent($email);
            $site = rtrim(env('APP_URL') ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
            send_mail($email, 'Reset your SakayCaluya password', [
                'heading' => 'Reset your password',
                'intro' => 'Tap the button to choose a new password.',
                'button' => ['Choose a new password', $site . '/auth/confirm?type=recovery&token_hash=' . rawurlencode($res['hashed_token'])],
                'note' => 'The link works once and expires soon. Did not ask for this? Ignore this email; your password stays the same.',
            ]);
        }
    }
    // Same answer either way, so nobody can test which emails have accounts.
    view('auth/check-email', ['title' => 'Check your email', 'email' => $email, 'reason' => 'reset'], 'auth');
}

function reset_form(array $errors = []): void
{
    if (!session_ok(false) || empty($_SESSION['reset_token']) || ($_SESSION['reset_until'] ?? 0) < time()) {
        flash('error', 'Your reset link expired. Ask for a new one.');
        redirect('/forgot');
    }
    view('auth/reset', ['title' => 'New password', 'errors' => $errors], 'auth', $errors ? 422 : 200);
}

function reset_submit(): void
{
    $password = input('password');
    $errors = [];
    if (strlen($password) < 8 || strlen($password) > 72) $errors['password'] = 'Use 8 to 72 characters.';
    elseif ($password !== input('password_confirm')) $errors['password_confirm'] = 'Passwords do not match.';
    if ($errors || empty($_SESSION['reset_token']) || ($_SESSION['reset_until'] ?? 0) < time()) {
        reset_form($errors);
        return;
    }
    [$status, $res] = supabase_auth('user', ['password' => $password], 'PUT', $_SESSION['reset_token']);
    if ($status !== 200) {
        reset_form(['password' => $status === 0 ? AUTH_DOWN : ($res['msg'] ?? 'Could not save that password. Try another one.')]);
        return;
    }
    unset($_SESSION['reset_token'], $_SESSION['reset_until']);
    flash('success', 'Password changed.');
    redirect('/me');
}

function logout(): void
{
    if (session_ok(false)) {
        session_regenerate_id(true);  // deletes the old session row
        $_SESSION = [];
    }
    flash('success', 'You are logged out.');
    redirect(in_admin_area() ? '/admin/login' : '/');
}

// ---------------------------------------------------------------- staff and admin sign-in

function admin_login_form(array $errors = [], array $old = []): void
{
    $u = current_user();
    if (!$errors && $u && in_array($u['role'], ['staff', 'admin'], true)) redirect('/admin');
    view('auth/admin-login', ['title' => 'Staff sign in', 'staffAuth' => true, 'errors' => $errors, 'old' => $old,
        'next' => safe_next($old['next'] ?? $_GET['next'] ?? null, '/admin')], 'auth', $errors ? 422 : 200);
}

function admin_login_submit(): void
{
    $email = mb_strtolower(input('email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $old = ['email' => $email, 'next' => safe_next($_POST['next'] ?? null, '/admin')];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        admin_login_form(['form' => 'Enter your email and password.'], $old);
        return;
    }
    [$userId, $error] = check_password($email, $password);
    if ($error) {
        admin_login_form(['form' => $error], $old);
        return;
    }
    $profile = q('select is_active, role::text as role from app.profiles where id = ?', [$userId])->fetch();
    if (!$profile || !$profile['is_active']) {
        admin_login_form(['form' => 'This account is disabled.'], $old);
        return;
    }
    if ($profile['role'] === 'passenger') {
        admin_login_form(['form' => 'This sign-in is for port staff. Passengers log in on the main login page.', 'passenger' => true], $old);
        return;
    }
    log_in($userId);
    flash('success', 'Signed in.');
    redirect(str_starts_with($old['next'], '/admin') ? $old['next'] : '/admin');
}
