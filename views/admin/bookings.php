<?php /** @var array $rows @var string $q @var string $status @var int $page @var bool $hasNext @var array $counts */
$chips = ['' => ['All', 'grid-3x3-gap', array_sum($counts)], 'held' => ['Legacy hold', 'hourglass-split', $counts['held'] ?? 0],
          'confirmed' => ['Reserved', 'check-circle', $counts['confirmed'] ?? 0], 'cancelled' => ['Cancelled', 'x-circle', $counts['cancelled'] ?? 0],
          'expired' => ['Expired', 'clock-history', $counts['expired'] ?? 0]];
$url = fn(array $c) => '/admin/bookings?' . http_build_query(array_filter(['q' => $q, 'status' => $status, 'page' => $page] + $c, fn($v) => $v !== '' && $v !== 1 && $v !== null));
?>
<div class="a-toolbar">
  <div class="a-chips">
    <?php foreach ($chips as $k => [$label, $ic, $n]): ?>
      <a class="chip<?= $status === $k ? ' active' : '' ?>" href="<?= e($url(['status' => $k, 'page' => 1])) ?>"><?= icon($ic) ?><?= e($label) ?><span class="count"><?= (int) $n ?></span></a>
    <?php endforeach ?>
  </div>
  <form class="search-box" method="get" action="/admin/bookings" role="search">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <?= icon('search') ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Ref, name or email" aria-label="Search bookings" autofocus>
  </form>
</div>

<section class="a-panel">
  <?php if (!$rows): ?><div class="a-empty"><?= icon('inbox') ?>No bookings match.</div><?php endif ?>
  <div class="a-table-wrap">
    <table class="a-table">
      <thead><tr><th>Booking</th><th>Trip</th><th class="text-center">Pax</th><th class="text-end">Total</th><th>Status</th><th class="text-end">Booked</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $b): $v = booking_view($b, []); ?>
          <tr class="row-link" data-href="/admin/bookings/<?= e($b['reference']) ?>">
            <td data-label="Booking"><div class="who"><span class="avatar avatar-xs"><?= e(initials((string) $b['customer'])) ?></span>
              <div><strong><?= e($b['customer']) ?></strong><small><a href="/admin/bookings/<?= e($b['reference']) ?>"><?= e($b['reference']) ?></a> · <?= icon($b['channel'] === 'counter' ? 'shop' : 'globe2') ?> <?= e($b['email'] ?? 'Walk-in') ?></small></div></div></td>
            <td data-label="Trip"><div class="who"><div><strong><?= e($b['origin']) ?> → <?= e($b['destination']) ?></strong><small><?= icon('calendar-event') ?> <?= e(ph_time($b['departure_at'], 'M j, g:i A')) ?></small></div></div></td>
            <td data-label="Pax" class="text-center text-nowrap"><?= icon('people') ?> <?= (int) $b['pax_count'] ?></td>
            <td data-label="Total" class="text-end text-nowrap"><strong class="text-dark"><?= money($b['total_centavos']) ?></strong></td>
            <td data-label="Status"><?= pill($v['tone'], $v['label'], $v['icon']) ?></td>
            <td data-label="Booked" class="text-end text-nowrap"><small class="text-muted"><?= icon('clock') ?> <?= e(time_ago($b['created_at'])) ?></small></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php if ($page > 1 || $hasNext): ?>
    <div class="a-pager">
      <?php if ($page > 1): ?><a class="btn btn-sm btn-light" href="<?= e($url(['page' => $page - 1])) ?>"><?= icon('chevron-left') ?>Prev</a><?php endif ?>
      <span class="small text-muted">Page <?= $page ?></span>
      <?php if ($hasNext): ?><a class="btn btn-sm btn-light" href="<?= e($url(['page' => $page + 1])) ?>">Next<?= icon('chevron-right') ?></a><?php endif ?>
    </div>
  <?php endif ?>
</section>
