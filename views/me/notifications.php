<?php /** @var array $items */
$unread = count(array_filter($items, fn($n) => $n['read_at'] === null)); ?>
<div class="page-head">
  <span class="icon-tile icon-tile-lg"><?= icon('bell') ?></span>
  <div><h1>Notifications</h1><p><?= $unread ?> unread</p></div>
  <?php if ($unread): ?>
    <form class="actions" method="post" action="/me/notifications/read"><?= csrf_field() ?><button class="btn btn-soft" type="submit"><?= icon('check2-all') ?>Mark all read</button></form>
  <?php endif ?>
</div>

<?php if (!$items): ?>
  <div class="card-sc empty"><span class="icon-tile icon-tile-lg"><?= icon('bell-slash') ?></span><h2>No notifications yet</h2><p>Booking updates and trip alerts show here.</p></div>
<?php endif ?>

<div class="card-sc">
  <?php foreach ($items as $n):
      [$ic, $tone, $title] = notification_meta($n['template']);
      $payload = json_decode((string) $n['payload'], true) ?: [];
      $detail = match ($n['template']) {
          'booking_cancelled' => !empty($payload['refund_centavos']) ? 'Refund ' . money($payload['refund_centavos']) . ' on its way.' : 'No refund due.',
          'trip_cancelled' => $payload['reason'] ?? 'Your reservation was cancelled. Any collected fare will be refunded.',
          'trip_delayed' => isset($payload['new_departure']) ? 'New departure ' . ph_time($payload['new_departure'], 'M j, g:i A') . '.' : '',
          'payment_refunded' => 'The trip was full when your payment arrived.',
          'booking_confirmed' => 'Show your QR to the collector, then pay cash at the port.',
          'checked_in' => (!empty($payload['cash_centavos']) ? money($payload['cash_centavos']) . ' cash received. ' : '') . 'Have a safe trip!',
          'booking_rescheduled' => 'Your QR ticket stays the same.',
          default => '',
      }; ?>
    <a class="notif<?= $n['read_at'] === null ? ' unread' : '' ?>" href="<?= $n['reference'] ? '/me/reservations/' . e($n['reference']) : '#' ?>">
      <span class="icon-tile tone-<?= $tone ?>"><?= icon($ic) ?></span>
      <div class="min-w-0 flex-grow-1">
        <div class="d-flex justify-content-between gap-2"><strong><?= e($title) ?></strong><small class="text-muted text-nowrap"><?= e(time_ago($n['created_at'])) ?></small></div>
        <?php if ($n['reference']): ?>
          <div class="small text-muted"><?= e($n['reference']) ?> · <?= e($n['origin']) ?> → <?= e($n['destination']) ?> · <?= e(ph_time($n['departure_at'], 'M j, g:i A')) ?></div>
        <?php endif ?>
        <?php if ($detail): ?><div class="small"><?= e($detail) ?></div><?php endif ?>
      </div>
    </a>
  <?php endforeach ?>
</div>
