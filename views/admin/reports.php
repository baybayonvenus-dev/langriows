<?php /** @var DateTimeImmutable $from @var DateTimeImmutable $to @var array $byRoute @var array $byDay @var array $byFare @var array $totals */
$maxRev = max(1, ...array_map(fn($d) => (int) $d['revenue'], $byDay ?: [['revenue' => 1]]));
$qs = 'from=' . $from->format('Y-m-d') . '&to=' . $to->format('Y-m-d');
?>
<div class="a-toolbar">
  <form class="d-flex gap-2 flex-wrap align-items-center" method="get" action="/admin/reports">
    <?= icon('calendar-range', 'text-primary') ?>
    <input class="form-control w-auto" type="date" name="from" value="<?= $from->format('Y-m-d') ?>" aria-label="From">
    <span class="text-muted">to</span>
    <input class="form-control w-auto" type="date" name="to" value="<?= $to->format('Y-m-d') ?>" aria-label="To">
    <button class="btn btn-soft" type="submit"><?= icon('funnel') ?>Apply</button>
  </form>
  <a class="btn btn-primary ms-auto" href="/admin/reports.csv?<?= e($qs) ?>"><?= icon('download') ?>Export CSV</a>
</div>

<div class="a-metrics">
  <div class="a-metric"><span class="a-metric-icon tone-violet"><?= icon('cash-stack') ?></span><div><strong><?= money($totals['revenue']) ?></strong><span>Revenue</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-blue"><?= icon('ticket-perforated') ?></span><div><strong><?= (int) $totals['bookings'] ?></strong><span>Bookings</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-green"><?= icon('people-fill') ?></span><div><strong><?= (int) $totals['passengers'] ?></strong><span>Passengers</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-amber"><?= icon('globe2') ?></span><div><strong><?= (int) $totals['online'] ?> / <?= (int) $totals['counter'] ?></strong><span>Online / walk-in</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-red"><?= icon('x-circle') ?></span><div><strong><?= (int) $totals['cancelled'] ?></strong><span>Cancelled</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-grey"><?= icon('arrow-counterclockwise') ?></span><div><strong><?= money($totals['refunds']) ?></strong><span>Refunded</span></div></div>
</div>

<section class="a-panel mb-4">
  <div class="a-panel-head"><h2><?= icon('graph-up') ?>Revenue by day</h2></div>
  <?php if (!$byDay): ?><div class="a-empty"><?= icon('bar-chart') ?>No paid trips in this range.</div><?php endif ?>
  <div class="bars bars-wide">
    <?php foreach ($byDay as $d): $h = (int) round($d['revenue'] / $maxRev * 100); ?>
      <div class="bar" title="<?= e($d['day']) ?>: <?= e(money($d['revenue'])) ?> · <?= (int) $d['passengers'] ?> pax">
        <div class="bar-track"><span style="height:<?= max(2, $h) ?>%"></span></div>
        <small><?= e((new DateTimeImmutable($d['day']))->format('j')) ?></small>
      </div>
    <?php endforeach ?>
  </div>
</section>

<div class="row g-4">
  <div class="col-xl-8">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('signpost-split') ?>By route</h2></div>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Route</th><th>Trips</th><th>Passengers</th><th>Occupancy</th><th>Revenue</th></tr></thead>
          <tbody>
            <?php foreach ($byRoute as $r): $occ = $r['capacity'] ? (int) round($r['passengers'] / $r['capacity'] * 100) : 0; ?>
              <tr>
                <td data-label="Route"><strong><?= e($r['route']) ?></strong></td>
                <td data-label="Trips"><?= (int) $r['trips'] ?></td>
                <td data-label="Passengers"><?= (int) $r['passengers'] ?></td>
                <td data-label="Occupancy"><div class="occ-cell"><div class="occ"><span style="width:<?= min(100, $occ) ?>%"></span></div><small><?= $occ ?>%</small></div></td>
                <td data-label="Revenue"><strong><?= money($r['revenue']) ?></strong></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <div class="col-xl-4">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('tags') ?>Fare types</h2></div>
      <ul class="a-list">
        <?php foreach ($byFare as $f): ?>
          <li><span class="a-metric-icon tone-green"><?= icon('person') ?></span><div><strong><?= e($f['label']) ?> · <?= (int) $f['passengers'] ?></strong><small>Discount given <?= money($f['discount']) ?></small></div></li>
        <?php endforeach ?>
        <?php if (!$byFare): ?><li class="text-muted small"><?= icon('inbox') ?> No passengers in range.</li><?php endif ?>
      </ul>
    </section>
  </div>
</div>
