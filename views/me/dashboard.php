<?php
/** @var array $user @var array $counts @var int $total @var ?array $next @var array $pending @var array $recent
 *  @var array $ports @var array $destinations @var array $advisories */
$first = explode(' ', $user['full_name'] ?: 'Passenger')[0];
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$caluyaId = array_column($ports, 'id', 'name')['Caluya'] ?? '';
?>

<?php foreach ($advisories as $a): ?>
  <div class="advisory-card advisory-<?= e($a['level']) ?>"><?= icon($a['level'] === 'info' ? 'info-circle-fill' : 'exclamation-triangle-fill') ?><div><strong><?= e($a['title']) ?></strong><span><?= e($a['body']) ?></span></div></div>
<?php endforeach ?>

<section class="u-hero">
  <?= hero_img('page-dashboard') ?>
  <div class="u-hero-body">
    <span class="u-hero-hi"><?= icon($hour < 18 ? 'sun' : 'moon-stars') ?><?= e($greet) ?></span>
    <h1>Welcome, <?= e($first) ?>!</h1>
    <p>Where are you sailing next?</p>
    <form class="u-hero-search" method="get" action="/me/book">
      <input type="hidden" name="from" value="<?= e($caluyaId) ?>">
      <label class="visually-hidden" for="d-to">Destination</label>
      <select class="form-select" id="d-to" name="to">
        <option value="">Any destination</option>
        <?php foreach ($ports as $p): if ($p['name'] === 'Caluya') continue; ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach ?>
      </select>
      <label class="visually-hidden" for="d-date">Date</label>
      <input class="form-control" type="date" id="d-date" name="date" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>">
      <button class="btn btn-primary" type="submit"><?= icon('search') ?><span>Find trips</span></button>
    </form>
  </div>
</section>

<div class="stat-grid">
  <a class="stat stat-blue" href="/me/reservations"><span class="icon-tile"><?= icon('ticket-perforated') ?></span><div><strong><?= $total ?></strong><span>Total</span></div></a>
  <a class="stat stat-green" href="/me/reservations?tab=upcoming"><span class="icon-tile tone-green"><?= icon('check-circle') ?></span><div><strong><?= $counts['upcoming'] ?></strong><span>Confirmed</span></div></a>
  <a class="stat stat-amber" href="/me/reservations?tab=pending"><span class="icon-tile tone-amber"><?= icon('hourglass-split') ?></span><div><strong><?= $counts['pending'] ?></strong><span>To pay</span></div></a>
  <a class="stat stat-red" href="/me/reservations?tab=cancelled"><span class="icon-tile tone-red"><?= icon('x-circle') ?></span><div><strong><?= $counts['cancelled'] ?></strong><span>Cancelled</span></div></a>
</div>

<?php foreach ($pending as $p): ?>
  <a class="pay-alert" href="/me/reservations/<?= e($p['reference']) ?>" data-hold>
    <span class="icon-tile tone-amber"><?= icon('hourglass-split') ?></span>
    <div class="min-w-0"><strong><?= e($p['origin']) ?> → <?= e($p['destination']) ?></strong>
      <span class="hold-live">Seats held · <span class="timer" data-countdown="<?= e(iso($p['hold_expires_at'])) ?>">--:--</span> left to pay</span>
      <span class="hold-done">Hold ended. Seats released.</span></div>
    <span class="btn btn-sm btn-warning ms-auto"><?= icon('wallet2') ?>Pay</span>
  </a>
<?php endforeach ?>

<div class="row g-4">
  <div class="col-xl-8">
    <?php if ($next): ?>
      <section class="next-card">
        <?= photo($next['boat_photo'], $next['boat_name'], 800, 450, 'next-photo') ?>
        <div class="next-body">
          <span class="next-label"><?= icon('alarm') ?>Next trip · <?= e(time_until($next['departure_at'])) ?></span>
          <h2><?= e($next['origin']) ?> <?= icon('arrow-right') ?> <?= e($next['destination']) ?></h2>
          <div class="next-facts">
            <span><?= icon('calendar-event') ?><?= e(ph_time($next['departure_at'], 'D, M j')) ?></span>
            <span><?= icon('clock') ?><?= e(ph_time($next['departure_at'], 'g:i A')) ?></span>
            <span><?= icon('life-preserver') ?><?= e($next['boat_name']) ?></span>
            <span><?= icon('people') ?><?= (int) $next['pax_count'] ?></span>
          </div>
          <div class="d-flex gap-2 flex-wrap mt-3">
            <a class="btn btn-light text-primary" href="/me/reservations/<?= e($next['reference']) ?>"><?= icon('qr-code') ?>Show ticket</a>
            <span class="ref ref-light"><?= e($next['reference']) ?></span>
          </div>
        </div>
      </section>
    <?php else: ?>
      <section class="card-sc empty">
        <span class="icon-tile icon-tile-lg"><?= icon('calendar-plus') ?></span>
        <h2>No upcoming trips</h2>
        <p>Your next adventure is one tap away.</p>
        <a class="btn btn-primary" href="/me/book"><?= icon('calendar-plus') ?>Book a trip</a>
      </section>
    <?php endif ?>

    <section class="card-sc mt-4">
      <div class="panel-head"><h2><?= icon('clock-history') ?>Recent bookings</h2><a href="/me/reservations" class="small fw-semibold">All <?= icon('arrow-right') ?></a></div>
      <?php if (!$recent): ?>
        <p class="text-muted px-4 pb-4 mb-0"><?= icon('inbox') ?> Nothing yet.</p>
      <?php endif ?>
      <?php foreach ($recent as $b): $v = $b['view']; ?>
        <a class="list-row" href="/me/reservations/<?= e($b['reference']) ?>">
          <span class="date-block date-block-sm"><small><?= e(ph_time($b['departure_at'], 'M')) ?></small><strong><?= e(ph_time($b['departure_at'], 'j')) ?></strong></span>
          <div class="min-w-0 flex-grow-1">
            <div class="fw-bold text-truncate"><?= e($b['origin']) ?> → <?= e($b['destination']) ?></div>
            <div class="small text-muted"><?= icon('clock') ?> <?= e(ph_time($b['departure_at'], 'g:i A')) ?> · <?= icon('people') ?> <?= (int) $b['pax_count'] ?> · <?= e($b['reference']) ?></div>
          </div>
          <?= pill($v['tone'], $v['label'], $v['icon']) ?>
        </a>
      <?php endforeach ?>
    </section>
  </div>

  <div class="col-xl-4">
    <section class="card-sc card-pad">
      <h2 class="panel-title"><?= icon('lightning-charge') ?>Quick actions</h2>
      <div class="quick-grid">
        <a href="/me/book"><span class="icon-tile"><?= icon('calendar-plus') ?></span>Book</a>
        <a href="/me/reservations"><span class="icon-tile tone-green"><?= icon('ticket-perforated') ?></span>Tickets</a>
        <a href="/me/notifications"><span class="icon-tile tone-amber"><?= icon('bell') ?></span>Alerts</a>
        <a href="/me/profile"><span class="icon-tile tone-violet"><?= icon('person-circle') ?></span>Profile</a>
        <a href="/schedules"><span class="icon-tile tone-blue"><?= icon('calendar3') ?></span>Schedules</a>
        <a href="/me/help"><span class="icon-tile tone-grey"><?= icon('headset') ?></span>Help</a>
      </div>
    </section>

    <section class="card-sc card-pad mt-4">
      <h2 class="panel-title"><?= icon('compass') ?>Where to next?</h2>
      <div class="dest-list">
        <?php foreach ($destinations as $d): ?>
          <a class="dest" href="/me/book?from=<?= e($caluyaId) ?>&to=<?= (int) $d['id'] ?>">
            <?= photo(route_photo($d['name']), $d['name'], 160, 120, 'dest-photo') ?>
            <div class="min-w-0"><strong><?= e($d['name']) ?></strong><span><?= icon('clock') ?> <?= e(duration((int) $d['minutes'])) ?> · from <?= money($d['fare']) ?></span></div>
            <?= icon('chevron-right', 'ms-auto text-muted') ?>
          </a>
        <?php endforeach ?>
      </div>
    </section>
  </div>
</div>
