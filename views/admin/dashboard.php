<?php /** @var array $user @var array $m @var array $today @var array $recent @var array $week */
$admin = is_admin($user);
$statusTone = ['scheduled' => ['blue', 'calendar-check'], 'boarding' => ['amber', 'door-open'], 'departed' => ['violet', 'arrow-up-right'], 'arrived' => ['green', 'flag'], 'cancelled' => ['red', 'x-octagon']];
?>
<div class="a-welcome">
  <div>
    <h2>Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['full_name'] ?: 'team')[0]) ?></h2>
    <p><?= icon('calendar-event') ?> <?= date('l, F j') ?> · <?= count($today) ?> trips today</p>
  </div>
  <a class="btn btn-primary" href="/admin/trips"><?= icon('qr-code-scan') ?>Start check-in</a>
</div>

<div class="a-metrics<?= $admin ? '' : ' a-metrics-4' ?>"><?php /* staff: 4 cards in one row; admin: 6 cards as 3 + 3 */ ?>
  <a class="a-metric" href="/admin/trips"><span class="a-metric-icon tone-blue"><?= icon('water') ?></span><div><strong><?= (int) $m['trips_today'] ?></strong><span>Trips today</span></div></a>
  <a class="a-metric" href="/admin/trips"><span class="a-metric-icon tone-green"><?= icon('people-fill') ?></span><div><strong><?= (int) $m['pax_today'] ?></strong><span>Passengers today</span></div></a>
  <a class="a-metric" href="/admin/bookings"><span class="a-metric-icon tone-amber"><?= icon('ticket-perforated') ?></span><div><strong><?= (int) $m['bookings_today'] ?></strong><span>Bookings today</span></div></a>
  <?php if ($admin): ?>
    <a class="a-metric" href="/admin/reports"><span class="a-metric-icon tone-violet"><?= icon('cash-stack') ?></span><div><strong><?= money($m['revenue_today']) ?></strong><span>Paid today</span></div></a>
  <?php endif ?>
  <a class="a-metric" href="/admin/bookings?status=held"><span class="a-metric-icon tone-amber"><?= icon('hourglass-split') ?></span><div><strong><?= (int) $m['holds_live'] ?></strong><span>Legacy holds</span></div></a>
  <?php if ($admin): ?>
    <a class="a-metric" href="/admin/bookings?status=cancelled"><span class="a-metric-icon tone-red"><?= icon('arrow-counterclockwise') ?></span><div><strong><?= (int) $m['refunds_open'] ?></strong><span>Refunds to send</span></div></a>
  <?php endif ?>
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('water') ?>Today's trips</h2><a href="/admin/trips"><?= icon('arrow-right') ?>All trips</a></div>
      <?php if (!$today): ?><div class="a-empty"><?= icon('calendar-x') ?>No trips left today. <a href="/admin/trips?date=<?= date('Y-m-d', strtotime('+1 day')) ?>">Tomorrow <?= icon('arrow-right') ?></a></div><?php else: ?>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Time</th><th>Route</th><th>Boat</th><th>Seats</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($today as $t): $pct = $t['capacity'] ? (int) round($t['seats_taken'] / $t['capacity'] * 100) : 0; [$tone, $ic] = $statusTone[$t['status']]; ?>
              <tr>
                <td data-label="Time"><strong><?= e(ph_time($t['departure_at'], 'g:i A')) ?></strong></td>
                <td data-label="Route"><?= e($t['origin_name']) ?> → <?= e($t['destination_name']) ?></td>
                <td data-label="Boat"><?= e($t['boat_name']) ?></td>
                <td data-label="Seats"><div class="occ-cell"><div class="occ"><span style="width:<?= min(100, $pct) ?>%"></span></div><small><?= (int) $t['seats_taken'] ?>/<?= (int) $t['capacity'] ?></small></div></td>
                <td data-label="Status"><?= pill($tone, ucfirst($t['status']), $ic) ?></td>
                <td class="text-end"><a class="btn btn-sm btn-soft" href="/admin/trips/<?= (int) $t['id'] ?>"><?= icon('box-arrow-in-right') ?>Open</a></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <?php endif ?>
    </section>

    <section class="a-panel mt-4">
      <div class="a-panel-head"><h2><?= icon('clock-history') ?>Recent reservations</h2><a href="/admin/bookings"><?= icon('arrow-right') ?>View all</a></div>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Passenger</th><th>Trip</th><th>Date</th><th>Total</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($recent as $b): $v = booking_view($b, []); ?>
              <tr class="row-link" data-href="/admin/bookings/<?= e($b['reference']) ?>">
                <td data-label="Passenger"><div class="who"><span class="avatar avatar-xs"><?= e(initials((string) $b['customer'])) ?></span><div><strong><?= e($b['customer']) ?></strong><small><?= e($b['reference']) ?> · <?= icon($b['channel'] === 'counter' ? 'shop' : 'globe2') ?></small></div></div></td>
                <td data-label="Trip"><?= e($b['origin']) ?> → <?= e($b['destination']) ?></td>
                <td data-label="Date"><?= e(ph_time($b['departure_at'], 'M j, g:i A')) ?></td>
                <td data-label="Total"><?= money($b['total_centavos']) ?></td>
                <td data-label="Status"><?= pill($v['tone'], $v['label'], $v['icon']) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <div class="col-xl-4">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('lightning-charge') ?>Quick actions</h2></div>
      <div class="a-quick">
        <a href="/admin/trips"><?= icon('qr-code-scan') ?><span>Check-in</span></a>
        <a href="/admin/bookings"><?= icon('search') ?><span>Find booking</span></a>
        <?php if ($admin): ?>
          <a href="/admin/trips#addTrip" class="tone-green"><?= icon('plus-circle') ?><span>Add trip</span></a>
          <a href="/admin/reports" class="tone-violet"><?= icon('bar-chart-line') ?><span>Reports</span></a>
          <a href="/admin/boats" class="tone-amber"><?= icon('life-preserver') ?><span>Boats</span></a>
          <a href="/admin/passengers" class="tone-blue"><?= icon('people') ?><span>Passengers</span></a>
        <?php endif ?>
      </div>
    </section>

    <section class="a-panel mt-4">
      <div class="a-panel-head"><h2><?= icon('graph-up') ?>Next 7 days</h2></div>
      <div class="bars">
        <?php foreach ($week as $w): $pct = $w['capacity'] ? (int) round($w['taken'] / $w['capacity'] * 100) : 0; ?>
          <div class="bar" title="<?= (int) $w['taken'] ?> of <?= (int) $w['capacity'] ?> seats">
            <span class="bar-val"><?= $pct ?>%</span>
            <div class="bar-track"><span style="height:<?= max(2, min(100, $pct)) ?>%"></span></div>
            <small><?= e((new DateTimeImmutable($w['day']))->format('D')) ?></small>
          </div>
        <?php endforeach ?>
      </div>
      <p class="small text-muted px-3 pb-3 mb-0"><?= icon('info-circle') ?> Seats booked vs seats offered.</p>
    </section>
  </div>
</div>
