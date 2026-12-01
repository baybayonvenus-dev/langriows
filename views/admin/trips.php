<?php /** @var array $user @var DateTimeImmutable $day @var array $trips @var array $routes @var array $boats */
$statusTone = ['scheduled' => ['blue', 'calendar-check'], 'boarding' => ['amber', 'door-open'], 'departed' => ['violet', 'arrow-up-right'], 'arrived' => ['green', 'flag'], 'cancelled' => ['red', 'x-octagon']];
$seatsTotal = array_sum(array_column($trips, 'capacity'));
$taken = array_sum(array_column($trips, 'seats_taken'));
?>
<div class="a-toolbar">
  <div class="a-chips">
    <?php for ($i = -1; $i <= 5; $i++): $d = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->modify("{$i} days"); ?>
      <a class="chip<?= $d->format('Y-m-d') === $day->format('Y-m-d') ? ' active' : '' ?>" href="/admin/trips?date=<?= $d->format('Y-m-d') ?>"><?= icon($i === 0 ? 'calendar-check' : 'calendar') ?><?= $i === 0 ? 'Today' : $d->format('D j') ?></a>
    <?php endfor ?>
  </div>
  <form class="d-flex gap-2" method="get" action="/admin/trips"><input class="form-control" type="date" name="date" value="<?= $day->format('Y-m-d') ?>" aria-label="Pick a date"><button class="btn btn-soft" type="submit"><?= icon('search') ?></button></form>
  <?php if (is_admin($user)): ?><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#addTrip"><?= icon('plus-lg') ?>Add trip</button><?php endif ?>
</div>

<div class="a-metrics a-metrics-4">
  <div class="a-metric"><span class="a-metric-icon tone-blue"><?= icon('water') ?></span><div><strong><?= count($trips) ?></strong><span>Trips</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-green"><?= icon('people-fill') ?></span><div><strong><?= (int) $taken ?></strong><span>Seats taken</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-amber"><?= icon('grid-3x3') ?></span><div><strong><?= (int) $seatsTotal ?></strong><span>Seats offered</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-violet"><?= icon('percent') ?></span><div><strong><?= $seatsTotal ? (int) round($taken / $seatsTotal * 100) : 0 ?>%</strong><span>Occupancy</span></div></div>
</div>

<section class="a-panel">
  <div class="a-panel-head"><h2><?= icon('calendar3') ?><?= e($day->format('l, F j')) ?></h2></div>
  <?php if (!$trips): ?><div class="a-empty"><?= icon('calendar-x') ?>No trips on this day.</div><?php endif ?>
  <div class="a-trip-grid">
    <?php foreach ($trips as $t): $pct = $t['capacity'] ? (int) round($t['seats_taken'] / $t['capacity'] * 100) : 0; [$tone, $ic] = $statusTone[$t['status']]; ?>
      <a class="a-trip" href="/admin/trips/<?= (int) $t['id'] ?>">
        <?= photo($t['photo_path'], $t['boat_name'], 320, 200, 'a-trip-photo') ?>
        <div class="a-trip-body">
          <div class="d-flex justify-content-between align-items-start gap-2"><strong class="a-trip-time"><?= e(ph_time($t['departure_at'], 'g:i A')) ?></strong><?= pill($tone, ucfirst($t['status']), $ic) ?></div>
          <div class="fw-bold"><?= e($t['origin_name']) ?> → <?= e($t['destination_name']) ?></div>
          <div class="small text-muted"><?= icon('life-preserver') ?> <?= e($t['boat_name']) ?></div>
          <div class="occ-cell mt-2"><div class="occ"><span style="width:<?= min(100, $pct) ?>%"></span></div><small><?= (int) $t['seats_taken'] ?>/<?= (int) $t['capacity'] ?></small></div>
        </div>
      </a>
    <?php endforeach ?>
  </div>
</section>

<?php if (is_admin($user)): ?>
<div class="modal fade" id="addTrip" tabindex="-1" aria-labelledby="addTripTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="/admin/trips/new">
      <?= csrf_field() ?>
      <div class="modal-header"><h2 class="modal-title h5" id="addTripTitle"><?= icon('plus-circle', 'text-primary') ?> Add one-off trip</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="t-route"><?= icon('signpost-split') ?> Route</label>
          <select class="form-select" id="t-route" name="route_id" required><?php foreach ($routes as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?> (<?= e(duration((int) $r['duration_minutes'])) ?>)</option><?php endforeach ?></select></div>
        <div class="col-12"><label class="form-label" for="t-boat"><?= icon('life-preserver') ?> Boat</label>
          <select class="form-select" id="t-boat" name="boat_id" required><?php foreach ($boats as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?> · <?= (int) $b['passenger_capacity'] ?> seats</option><?php endforeach ?></select></div>
        <div class="col-7"><label class="form-label" for="t-date"><?= icon('calendar-event') ?> Date</label><input class="form-control" type="date" id="t-date" name="date" value="<?= $day->format('Y-m-d') ?>" required></div>
        <div class="col-5"><label class="form-label" for="t-time"><?= icon('clock') ?> Time</label><input class="form-control" type="time" id="t-time" name="time" required></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary" type="submit"><?= icon('plus-lg') ?>Add trip</button></div>
    </form>
  </div>
</div>
<?php endif ?>
