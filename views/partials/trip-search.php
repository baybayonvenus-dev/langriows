<?php
/** Search form, date strip, trip list and summary. Needs schedule_data() vars + $base (this page's path). */
$portName = array_column($ports, 'name', 'id');
$query = fn(array $change) => $base . '?' . http_build_query(array_filter(
    array_merge(['from' => $from, 'to' => $to, 'date' => $date->format('Y-m-d'), 'pax' => $pax], $change),
    fn($v) => $v !== null && $v !== ''
));
$heading = ($from ? $portName[$from] ?? 'Any port' : 'All ports') . ($to ? ' → ' . ($portName[$to] ?? 'any port') : '');
$cutoff = (int) $settings['online_cutoff_minutes'];
$bookBase = '/me/book/';
?>
<form class="card-sc card-pad filter-card" method="get" action="<?= e($base) ?>">
  <div class="row g-3 align-items-end filter-row">
    <div class="col-6 col-lg-3">
      <label class="form-label" for="f-from"><?= icon('geo-alt') ?> From</label>
      <select class="form-select" id="f-from" name="from">
        <option value="">Any port</option>
        <?php foreach ($ports as $p): ?><option value="<?= (int) $p['id'] ?>"<?= $from === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?>
      </select>
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label" for="f-to"><?= icon('pin-map') ?> To</label>
      <select class="form-select" id="f-to" name="to">
        <option value="">Any port</option>
        <?php foreach ($ports as $p): ?><option value="<?= (int) $p['id'] ?>"<?= $to === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?>
      </select>
    </div>
    <div class="col-7 col-lg-3">
      <label class="form-label" for="f-date"><?= icon('calendar-event') ?> Date</label>
      <input class="form-control" type="date" id="f-date" name="date" value="<?= $date->format('Y-m-d') ?>"
             min="<?= $today->format('Y-m-d') ?>" max="<?= $today->modify('+60 days')->format('Y-m-d') ?>">
    </div>
    <div class="col-5 col-lg-1">
      <label class="form-label" for="f-pax"><?= icon('people') ?> Pax</label>
      <select class="form-select" id="f-pax" name="pax">
        <?php for ($i = 1; $i <= 10; $i++): ?><option value="<?= $i ?>"<?= $pax === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?>
      </select>
    </div>
    <div class="col-12 col-lg-2">
      <button class="btn btn-primary w-100" type="submit"><?= icon('search') ?>Search</button>
    </div>
  </div>
</form>

<nav class="date-strip my-4" aria-label="Pick a date">
  <?php for ($i = 0; $i < 7; $i++):
      $d = $stripStart->modify("+{$i} days");
      $key = $d->format('Y-m-d');
      $n = (int) ($counts[$key] ?? 0);
      $on = $key === $date->format('Y-m-d'); ?>
    <a class="date-chip<?= $on ? ' active' : '' ?>" href="<?= e($query(['date' => $key])) ?>"<?= $on ? ' aria-current="date"' : '' ?>>
      <small><?= $key === $today->format('Y-m-d') ? 'Today' : $d->format('D') ?></small>
      <strong><?= $d->format('M j') ?></strong>
      <span class="count"><?= $n ? $n . ' trip' . ($n === 1 ? '' : 's') : 'No trips' ?></span>
    </a>
  <?php endfor ?>
</nav>

<div class="row g-4">
  <div class="col-lg-8 trip-results">
    <div class="d-flex align-items-center justify-content-between mb-3 gap-2 flex-wrap">
      <h2 class="h5 fw-bold mb-0"><?= icon('signpost-split', 'text-primary me-1') ?><?= e($heading) ?> · <?= $date->format('D, M j') ?></h2>
      <?= pill('blue', count($trips) . ' trip' . (count($trips) === 1 ? '' : 's'), 'water') ?>
    </div>

    <?php if (!$ok): ?>
      <div class="card-sc empty">
        <span class="icon-tile icon-tile-lg tone-amber"><?= icon('wifi-off') ?></span>
        <h2>Schedules are not loading</h2>
        <p>Please try again in a minute.</p>
        <a class="btn btn-primary" href="<?= e($query([])) ?>"><?= icon('arrow-clockwise') ?>Try again</a>
      </div>
    <?php elseif (!$trips): ?>
      <div class="card-sc empty">
        <span class="icon-tile icon-tile-lg"><?= icon('calendar-x') ?></span>
        <h2>No trips on this date</h2>
        <p>Today's trips may have left. Try the next day.</p>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
          <a class="btn btn-primary" href="<?= e($query(['date' => $date->modify('+1 day')->format('Y-m-d')])) ?>">Next day <?= icon('arrow-right') ?></a>
          <?php if ($from || $to): ?><a class="btn btn-outline-primary" href="<?= e($query(['from' => null, 'to' => null])) ?>"><?= icon('globe2') ?>All ports</a><?php endif ?>
        </div>
      </div>
    <?php else: ?>
      <div class="d-grid gap-3">
        <?php foreach ($trips as $t) require ROOT . '/views/partials/trip-card.php'; ?>
      </div>
    <?php endif ?>
  </div>

  <div class="col-lg-4 trip-aside">
    <aside class="card-sc card-pad summary-panel" data-summary aria-live="polite">
      <h2 class="h6 fw-bold mb-3 summary-title"><?= icon('receipt', 'text-primary me-1') ?>Reservation summary</h2>
      <div class="summary-empty">
        <span class="icon-tile icon-tile-lg mb-2"><?= icon('ticket-perforated') ?></span>
        <p class="mb-0">Tap <strong>Reserve</strong> on a trip to see your total here.</p>
      </div>
      <div class="summary-filled" hidden>
        <div class="fw-bold mb-1" data-s="route"></div>
        <div class="small text-muted mb-3"><?= icon('calendar-event') ?> <span data-s="when"></span></div>
        <div class="summary-rows">
          <div class="summary-row"><span><?= icon('life-preserver') ?> Boat</span><strong data-s="boat"></strong></div>
          <div class="summary-row"><span><?= icon('people') ?> Passengers</span><strong data-s="pax"></strong></div>
        </div>
        <div class="d-flex align-items-center justify-content-between gap-3 mt-3">
          <div><span class="small text-muted d-block">Total</span><span class="price fs-5" data-s="total"></span></div>
          <a class="btn btn-primary" data-s-href href="#"><?= icon('arrow-right-circle') ?>Continue</a>
        </div>
        <p class="small text-muted mt-3 mb-0 summary-note"><?= icon('tags') ?> Student, senior and PWD discounts apply on the next step.</p>
      </div>
      <div class="summary-help mt-3">
        <div><?= icon('qr-code') ?><span>Reserve now · pay the collector</span></div>
        <div><?= icon('door-closed') ?><span>Closes <?= $cutoff ?> min before</span></div>
        <div><?= icon('qr-code') ?><span>QR e-ticket</span></div>
        <div><?= icon('x-circle') ?><span>Cancel within <?= CANCEL_WINDOW_MINUTES ?> min of booking</span></div>
      </div>
    </aside>
  </div>
</div>
