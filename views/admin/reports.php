<?php /** @var DateTimeImmutable $from @var DateTimeImmutable $to @var array $byRoute @var array $byDay @var array $byFare @var array $totals */
$tz = new DateTimeZone('Asia/Manila');
$today = new DateTimeImmutable('today', $tz);
$range = fn(DateTimeImmutable $a, DateTimeImmutable $b) => '/admin/reports?from=' . $a->format('Y-m-d') . '&to=' . $b->format('Y-m-d');
$presets = [
    'Today' => [$today, $today],
    'Last 7 days' => [$today->modify('-6 days'), $today],
    'Last 30 days' => [$today->modify('-29 days'), $today],
    'This month' => [$today->modify('first day of this month'), $today],
];
$isRange = fn(array $p) => $p[0]->format('Y-m-d') === $from->format('Y-m-d') && $p[1]->format('Y-m-d') === $to->format('Y-m-d');

// Every day in the range gets a bar (zero when nothing was collected), up to 62 days.
$days = [];
$byDayKey = array_column($byDay, null, 'day');
$span = (int) $from->diff($to)->days + 1;
if ($span <= 62) {
    for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
        $k = $d->format('Y-m-d');
        $days[] = ['day' => $k, 'revenue' => (int) ($byDayKey[$k]['revenue'] ?? 0), 'passengers' => (int) ($byDayKey[$k]['passengers'] ?? 0)];
    }
} else {
    $days = $byDay;
}
$maxRev = max(1, ...array_map(fn($d) => (int) $d['revenue'], $days ?: [['revenue' => 1]]));
$best = $days ? array_reduce($days, fn($c, $d) => (int) $d['revenue'] > (int) ($c['revenue'] ?? -1) ? $d : $c, []) : [];
$labelEvery = max(1, (int) ceil(count($days) / 16));
$totalFarePax = max(1, array_sum(array_map(fn($f) => (int) $f['passengers'], $byFare)));
$fareIcons = ['regular' => 'person', 'student' => 'mortarboard', 'senior' => 'person-heart', 'pwd' => 'universal-access', 'child' => 'balloon', 'infant' => 'emoji-smile'];
usort($byRoute, fn($x, $y) => [(int) $y['revenue'], (int) $y['passengers']] <=> [(int) $x['revenue'], (int) $x['passengers']]);
$qs = 'from=' . $from->format('Y-m-d') . '&to=' . $to->format('Y-m-d');
?>
<div class="report-toolbar">
  <div class="a-chips">
    <?php foreach ($presets as $label => $p): ?>
      <a class="chip<?= $isRange($p) ? ' active' : '' ?>" href="<?= e($range(...$p)) ?>"><?= e($label) ?></a>
    <?php endforeach ?>
  </div>
  <form class="report-range" method="get" action="/admin/reports">
    <?= icon('calendar-range', 'text-primary') ?>
    <input class="form-control form-control-sm" type="date" name="from" value="<?= $from->format('Y-m-d') ?>" aria-label="From">
    <span class="text-muted small">to</span>
    <input class="form-control form-control-sm" type="date" name="to" value="<?= $to->format('Y-m-d') ?>" aria-label="To">
    <button class="btn btn-soft btn-sm" type="submit"><?= icon('funnel') ?>Apply</button>
  </form>
  <a class="btn btn-primary btn-sm" href="/admin/reports.csv?<?= e($qs) ?>"><?= icon('download') ?>Export CSV</a>
</div>

<div class="a-metrics a-metrics-4">
  <div class="a-metric is-primary"><span class="a-metric-icon"><?= icon('cash-stack') ?></span><div><strong><?= money($totals['revenue']) ?></strong><span>Collected</span><small class="a-metric-sub"><?= e($from->format('M j')) ?> – <?= e($to->format('M j, Y')) ?></small></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-green"><?= icon('people-fill') ?></span><div><strong><?= (int) $totals['passengers'] ?></strong><span>Passengers</span><small class="a-metric-sub">On confirmed bookings</small></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-blue"><?= icon('ticket-perforated') ?></span><div><strong><?= (int) $totals['bookings'] ?></strong><span>Bookings</span><small class="a-metric-sub"><?= (int) $totals['online'] ?> online · <?= (int) $totals['counter'] ?> walk-in</small></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-red"><?= icon('arrow-counterclockwise') ?></span><div><strong><?= money($totals['refunds']) ?></strong><span>Refunded</span><small class="a-metric-sub"><?= (int) $totals['cancelled'] ?> cancelled</small></div></div>
</div>

<section class="a-panel mb-4">
  <div class="a-panel-head">
    <h2><?= icon('graph-up') ?>Collected by day</h2>
    <?php if ((int) $totals['revenue'] > 0 && $best): ?>
      <span class="small text-muted"><?= icon('trophy', 'text-warning') ?> Best day <?= e((new DateTimeImmutable($best['day']))->format('M j')) ?> · <strong class="text-body"><?= money($best['revenue']) ?></strong></span>
    <?php endif ?>
  </div>
  <?php if ((int) $totals['revenue'] === 0): ?>
    <div class="report-empty">
      <span class="icon-tile icon-tile-lg"><?= icon('bar-chart') ?></span>
      <strong>Nothing collected in this range</strong>
      <span>Cash shows here after the collector scans a ticket and confirms payment.</span>
    </div>
  <?php else: ?>
    <div class="report-chart">
      <span class="report-max"><?= money($maxRev) ?></span>
      <div class="bars bars-wide">
        <?php foreach ($days as $i => $d): $h = (int) round($d['revenue'] / $maxRev * 100); $dt = new DateTimeImmutable($d['day']); ?>
          <div class="bar<?= (int) $d['revenue'] === 0 ? ' is-zero' : '' ?>" title="<?= e($dt->format('D, M j')) ?>: <?= e(money($d['revenue'])) ?> · <?= (int) $d['passengers'] ?> pax">
            <div class="bar-track"><span style="height:<?= max(2, $h) ?>%"></span></div>
            <small><?= $i % $labelEvery === 0 ? e($i === 0 || $dt->format('j') === '1' ? $dt->format('M j') : $dt->format('j')) : '&nbsp;' ?></small>
          </div>
        <?php endforeach ?>
      </div>
    </div>
  <?php endif ?>
</section>

<div class="row g-4">
  <div class="col-xl-8">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('signpost-split') ?>By route</h2><span class="small text-muted"><?= count($byRoute) ?> routes</span></div>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Route</th><th>Trips</th><th>Passengers</th><th>Occupancy</th><th class="text-end">Cash</th></tr></thead>
          <tbody>
            <?php foreach ($byRoute as $r): $occ = $r['capacity'] ? (int) round($r['passengers'] / $r['capacity'] * 100) : 0; ?>
              <tr>
                <td data-label="Route"><strong><?= e($r['route']) ?></strong></td>
                <td data-label="Trips"><?= (int) $r['trips'] ?></td>
                <td data-label="Passengers"><?= (int) $r['passengers'] ?></td>
                <td data-label="Occupancy"><div class="occ-cell"><div class="occ"><span style="width:<?= min(100, $occ) ?>%"></span></div><small><?= $occ ?>%</small></div></td>
                <td data-label="Cash" class="text-end"><strong class="<?= (int) $r['revenue'] > 0 ? '' : 'text-muted' ?>"><?= money($r['revenue']) ?></strong></td>
              </tr>
            <?php endforeach ?>
            <?php if (!$byRoute): ?><tr><td colspan="5" class="text-muted text-center py-4"><?= icon('inbox') ?> No trips in this range.</td></tr><?php endif ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <div class="col-xl-4">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('tags') ?>Fare types</h2></div>
      <ul class="a-list fare-share">
        <?php foreach ($byFare as $f): $pct = (int) round($f['passengers'] / $totalFarePax * 100); ?>
          <li>
            <span class="a-metric-icon tone-green"><?= icon($fareIcons[$f['code']] ?? 'person') ?></span>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between gap-2"><strong><?= e($f['label']) ?></strong><span class="small fw-bold"><?= (int) $f['passengers'] ?> · <?= $pct ?>%</span></div>
              <div class="occ my-1"><span style="width:<?= $pct ?>%"></span></div>
              <small class="text-muted">Discount given <?= money($f['discount']) ?></small>
            </div>
          </li>
        <?php endforeach ?>
        <?php if (!$byFare): ?><li class="text-muted small"><?= icon('inbox') ?> No passengers in this range.</li><?php endif ?>
      </ul>
    </section>
  </div>
</div>
