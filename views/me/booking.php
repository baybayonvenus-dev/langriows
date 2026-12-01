<?php
/** @var array $user @var array $b @var array $fareLabels */
$v = $b['view'];
$ref = $b['reference'];
$qr = $v['show_ticket'];
$boardedCount = count(array_filter($b['passengers'], fn($p) => $p['boarding_status'] === 'boarded'));
$steps = [
    ['ticket-perforated', 'Booked', true],
    ['cash-coin', 'Cash received', (int) $b['net_paid'] >= (int) $b['total_centavos']],
    ['qr-code-scan', 'Boarded', $boardedCount > 0],
    ['flag', 'Arrived', $b['trip_status'] === 'arrived'],
];
?>
<div class="page-head">
  <a class="icon-btn" href="/me/reservations" aria-label="Back to bookings"><?= icon('arrow-left') ?></a>
  <div><h1><?= e($b['origin']) ?> → <?= e($b['destination']) ?></h1><p><span class="ref"><?= e($ref) ?></span> <?= pill($v['tone'], $v['label'], $v['icon']) ?></p></div>
</div>

<?php if ($v['show_ticket']): ?>
  <div class="status-banner tone-blue">
    <span class="icon-tile"><?= icon('qr-code-scan') ?></span>
    <div><strong><?= (int) $b['net_paid'] >= (int) $b['total_centavos'] ? 'Fare received' : 'Reserved · pay the collector' ?></strong>
      <span>Show your QR ticket to the collector. After scanning, pay cash and get checked in.</span></div>
  </div>
<?php elseif ($b['status'] === 'cancelled'): ?>
  <div class="status-banner tone-red"><span class="icon-tile tone-red"><?= icon('x-octagon') ?></span>
    <div><strong><?= $b['cancel_type'] === 'operator' ? 'Trip cancelled by the operator' : 'Booking cancelled' ?></strong>
      <span><?= $b['cancel_reason'] ? e($b['cancel_reason']) . ' · ' : '' ?><?= (int) $b['refunded'] > 0 ? 'Refund ' . money($b['refunded']) . ((int) $b['refunds_open'] ? ' processing' : ' sent') : 'No refund due' ?></span></div></div>
<?php endif ?>

<div class="row g-4">
  <div class="col-lg-7">
    <section class="card-sc ticket-card">
      <div class="ticket-top">
        <?= photo($b['boat_photo'], $b['boat_name'], 800, 360, 'ticket-photo') ?>
        <div class="ticket-route">
          <div><strong><?= e(ph_time($b['departure_at'], 'g:i A')) ?></strong><span><?= e($b['origin']) ?></span></div>
          <div class="ticket-boat"><?= icon('arrow-right') ?><small><?= e($b['boat_name']) ?></small></div>
          <div class="text-end"><strong><?= e(ph_time($b['arrival_at'], 'g:i A')) ?></strong><span><?= e($b['destination']) ?></span></div>
        </div>
      </div>
      <div class="ticket-facts">
        <div><?= icon('calendar-event') ?><span>Date</span><strong><?= e(ph_time($b['departure_at'], 'D, M j, Y')) ?></strong></div>
        <div><?= icon('people') ?><span>Passengers</span><strong><?= (int) $b['pax_count'] ?></strong></div>
        <div><?= icon('cash-coin') ?><span>Total</span><strong><?= money($b['total_centavos']) ?></strong></div>
        <div><?= icon('signpost') ?><span>Via</span><strong><?= e($b['via'] ?: 'Direct') ?></strong></div>
      </div>
      <?php if ($qr): ?>
        <div class="ticket-qr-row">
          <div class="ticket-qr" data-qr="<?= e($ref) ?>" role="img" aria-label="QR code for booking <?= e($ref) ?>"></div>
          <div>
            <div class="ref ref-lg"><?= e($ref) ?></div>
            <p class="small text-muted mt-2 mb-3"><?= icon('phone') ?> Show this QR to the collector before paying cash. <?= icon('download') ?> Save it as a picture for weak signal.</p>
            <?php $ticketImg = [
                'ref' => $ref, 'origin' => $b['origin'], 'destination' => $b['destination'],
                'depart' => ph_time($b['departure_at'], 'g:i A'), 'arrive' => ph_time($b['arrival_at'], 'g:i A'),
                'date' => ph_time($b['departure_at'], 'D, M j, Y'), 'pax' => (int) $b['pax_count'],
                'total' => money($b['total_centavos']), 'boat' => $b['boat_name'],
            ]; ?>
            <div class="d-flex gap-2 flex-wrap">
              <button class="btn btn-primary btn-sm" type="button" data-save-ticket="<?= e(json_encode($ticketImg)) ?>"><?= icon('download') ?>Save QR</button>
              <button class="btn btn-soft btn-sm" type="button" data-print><?= icon('printer') ?>Print</button>
              <button class="btn btn-light btn-sm" type="button" data-copy="<?= e($ref) ?>"><?= icon('copy') ?>Copy ref</button>
            </div>
          </div>
        </div>
      <?php endif ?>
      <?= amenity_icons($b['amenities'], true) ?>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="card-sc card-pad">
      <h2 class="panel-title"><?= icon('signpost-split') ?>Progress</h2>
      <ol class="timeline">
        <?php foreach ($steps as [$ic, $label, $done]): ?>
          <li class="<?= $done ? 'done' : '' ?>"><span><?= icon($done ? 'check-lg' : $ic) ?></span><?= e($label) ?></li>
        <?php endforeach ?>
      </ol>
    </section>

    <section class="card-sc card-pad mt-4">
      <h2 class="panel-title"><?= icon('people') ?>Passengers</h2>
      <ul class="pax-list">
        <?php foreach ($b['passengers'] as $p): ?>
          <li>
            <span class="avatar avatar-xs"><?= e(initials($p['full_name'])) ?></span>
            <div class="min-w-0">
              <div class="fw-semibold text-truncate"><?= e($p['full_name']) ?></div>
              <small class="text-muted"><?= e($fareLabels[$p['fare_type']] ?? $p['fare_type']) ?></small>
            </div>
            <?php if ($p['boarding_status'] === 'boarded'): ?><?= pill('violet', 'Boarded', 'check2') ?>
            <?php elseif ($p['boarding_status'] === 'no_show'): ?><?= pill('grey', 'No-show', 'person-x') ?>
            <?php else: ?><span class="ms-auto fw-semibold"><?= money($p['fare_centavos']) ?></span><?php endif ?>
          </li>
        <?php endforeach ?>
      </ul>
      <div class="summary-row border-0 pt-3"><span class="fw-bold">Total</span><strong><?= money($b['total_centavos']) ?></strong></div>
      <?php if ((int) $b['net_paid'] > 0): ?><div class="summary-row border-0 pt-0 text-muted"><span><?= icon('check-circle') ?> Paid</span><span><?= money($b['net_paid']) ?></span></div><?php endif ?>
    </section>

    <?php if ($v['movable'] || $v['cancellable'] || $v['show_ticket']): ?>
      <section class="card-sc card-pad mt-4">
        <h2 class="panel-title"><?= icon('gear') ?>Manage</h2>
        <div class="d-grid gap-2">
          <?php if ($v['movable']): ?>
            <a class="btn btn-soft" href="/me/reservations/<?= e($ref) ?>/move"><?= icon('arrow-left-right') ?>Move to another trip</a>
          <?php endif ?>
          <?php if ($v['cancellable']): ?>
            <div class="cancel-window" data-hold>
              <form method="post" action="/me/reservations/cancel" data-confirm="<?= e($v['refund_text']) ?>" data-confirm-title="Cancel <?= e($ref) ?>?" data-confirm-ok="Cancel booking">
                <?= csrf_field() ?><input type="hidden" name="reference" value="<?= e($ref) ?>"><input type="hidden" name="back" value="/me/reservations/<?= e($ref) ?>">
                <button class="btn btn-outline-danger w-100" type="submit"><?= icon('x-circle') ?>Cancel booking</button>
              </form>
              <p class="cancel-note hold-live"><?= icon('hourglass-split') ?> You can cancel for <strong class="timer" data-countdown="<?= e(date(DATE_ATOM, $v['cancel_until'])) ?>">--:--</strong> more</p>
              <p class="cancel-note hold-done"><?= icon('lock') ?> Cancel time is over. Bookings can only be cancelled within <?= CANCEL_WINDOW_MINUTES ?> minutes.</p>
            </div>
          <?php elseif ($v['show_ticket']): ?>
            <p class="cancel-note"><?= icon('lock') ?> Bookings can only be cancelled within <?= CANCEL_WINDOW_MINUTES ?> minutes of booking.</p>
          <?php endif ?>
        </div>
      </section>
    <?php endif ?>
  </div>
</div>
