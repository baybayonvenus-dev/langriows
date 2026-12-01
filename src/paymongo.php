<?php
declare(strict_types=1);

// PayMongo Checkout (GCash, Maya, cards). Test keys work without a business account.
// Env: PAYMONGO_SECRET_KEY (sk_test_... / sk_live_...), PAYMONGO_WEBHOOK_SECRET (whsk_...).

function paymongo_enabled(): bool
{
    return env('PAYMONGO_SECRET_KEY') !== null;
}

function paymongo(string $method, string $path, ?array $body = null): array
{
    $ch = curl_init('https://api.paymongo.com/v1/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => env('PAYMONGO_SECRET_KEY') . ':',
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    $raw = curl_exec($ch);
    if ($raw === false) throw new RuntimeException('PayMongo unreachable: ' . curl_error($ch));
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($status >= 400) throw new RuntimeException("PayMongo HTTP {$status}: " . substr((string) $raw, 0, 500));
    return json_decode((string) $raw, true) ?: [];
}

/** Paymongo-Signature: t=<unix>,te=<test sig>,li=<live sig>; sig = HMAC-SHA256("t.payload", webhook secret). */
function paymongo_signature_ok(string $payload, string $header): bool
{
    $secret = env('PAYMONGO_WEBHOOK_SECRET');
    if (!$secret || $header === '') return false;
    $parts = [];
    foreach (explode(',', $header) as $kv) {
        [$k, $v] = array_pad(explode('=', trim($kv), 2), 2, '');
        $parts[$k] = $v;
    }
    if (empty($parts['t']) || abs(time() - (int) $parts['t']) > 300) return false;  // 5-minute replay window
    $expected = hash_hmac('sha256', $parts['t'] . '.' . $payload, $secret);
    foreach (['te', 'li'] as $k) {
        if (!empty($parts[$k]) && hash_equals($expected, $parts[$k])) return true;
    }
    return false;
}

/** POST /webhooks/paymongo. Confirms the booking through app.confirm_payment (safe to receive twice). */
function paymongo_webhook(): void
{
    $payload = file_get_contents('php://input') ?: '';
    if (!paymongo_signature_ok($payload, $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '')) {
        http_response_code(401);
        return;
    }
    $event = json_decode($payload, true) ?: [];
    $session = $event['data']['attributes']['data'] ?? [];
    $payment = $session['attributes']['payments'][0] ?? null;
    if (($event['data']['attributes']['type'] ?? '') !== 'checkout_session.payment.paid'
        || ($payment['attributes']['status'] ?? '') !== 'paid') {
        http_response_code(200);  // not an event we act on
        return;
    }
    try {
        q('select app.confirm_payment(?, ?, ?, ?::jsonb)',
            [$session['id'], $payment['id'], (int) $payment['attributes']['amount'], $payload]);
        http_response_code(200);
    } catch (PDOException $e) {
        if (db_error_code($e) === 'PAYMENT_NOT_FOUND') {
            http_response_code(200);  // a session we did not create
            return;
        }
        error_log('confirm_payment from webhook failed: ' . $e->getMessage());
        http_response_code(500);  // PayMongo retries
    }
}

/** Asks PayMongo directly (for "Check payment again", when a webhook is late). Returns confirm_payment's result or null. */
function paymongo_sync(string $checkoutSessionId): ?string
{
    $s = paymongo('GET', 'checkout_sessions/' . rawurlencode($checkoutSessionId));
    $payment = $s['data']['attributes']['payments'][0] ?? null;
    if (($payment['attributes']['status'] ?? '') !== 'paid') return null;
    return (string) q('select app.confirm_payment(?, ?, ?, ?::jsonb)',
        [$checkoutSessionId, $payment['id'], (int) $payment['attributes']['amount'], json_encode($s)])->fetchColumn();
}
