<?php
/** One trip in a schedule list. Needs $t (trip_availability row + amenities), $pax, $cutoff, $bookBase. */
$departs = strtotime($t['departure_at']);
$left = (int) $t['seats_left'];
$closed = $t['status'] !== 'scheduled' || time() > $departs - $cutoff * 60;
$bookable = !$closed && $left >= $pax;
[$pillTone, $pillText, $pillIcon] = match (true) {
    $t['status'] === 'cancelled' => ['red', 'Cancelled', 'x-octagon'],
    in_array($t['status'], ['departed', 'arrived'], true) => ['grey', 'Departed', 'arrow-up-right'],
    $closed => ['grey', 'Closed online', 'door-closed'],
    $left <= 0 => ['red', 'Sold out', 'slash-circle'],
    $left < $pax => ['amber', "Only {$left} left", 'exclamation-triangle'],
    $left <= 10 => ['amber', "{$left} seats left", 'fire'],
    default => ['green', "{$left} seats", 'person-check'],
};
$href = $bookBase . (int) $t['id'] . '?pax=' . $pax;
$selection = json_encode([
    'route' => $t['origin_name'] . ' → ' . $t['destination_name'],
    'when' => ph_time($t['departure_at'], 'D, M j · g:i A'),
    'boat' => $t['boat_name'],
    'pax' => $pax,
    'fare' => money($t['fare_centavos']),
    'total' => money((int) $t['fare_centavos'] * $pax),
    'href' => $href,
]);
$occupancy = $t['capacity'] > 0 ? min(100, (int) round(((int) $t['seats_taken']) / $t['capacity'] * 100)) : 0;
?>
<article class="card-sc trip-card<?= $bookable ? '' : ' is-off' ?>">
  <?= photo($t['photo_path'], $t['boat_name'], 360, 240, 'trip-photo') ?>
  <div class="trip-info">
    <div class="trip-times">
      <div><strong><?= e(ph_time($t['departure_at'], 'g:i')) ?><small><?= e(ph_time($t['departure_at'], 'A')) ?></small></strong><span><?= e($t['origin_name']) ?></span></div>
      <div class="trip-line"><span><?= icon('clock') ?><?= e(duration((int) $t['duration_minutes'])) ?></span></div>
      <div><strong><?= e(ph_time($t['arrival_at'], 'g:i')) ?><small><?= e(ph_time($t['arrival_at'], 'A')) ?></small></strong><span><?= e($t['destination_name']) ?></span></div>
    </div>
    <div class="meta mt-2">
      <span><?= icon('life-preserver') ?><?= e($t['boat_name']) ?></span>
      <?php if ($t['via_name']): ?><span><?= icon('signpost') ?>via <?= e($t['via_name']) ?></span><?php endif ?>
    </div>
    <?= amenity_icons($t['amenities'] ?? null) ?>
    <div class="occ mt-2" title="<?= $occupancy ?>% full"><span style="width:<?= $occupancy ?>%"></span></div>
    <?php if ($t['status'] === 'cancelled' && $t['cancel_reason']): ?>
      <div class="small text-danger mt-1"><?= icon('exclamation-triangle') ?> <?= e($t['cancel_reason']) ?></div>
    <?php endif ?>
  </div>
  <div class="trip-side">
    <?= pill($pillTone, $pillText, $pillIcon) ?>
    <div class="price"><?= money($t['fare_centavos']) ?><small>/pax</small></div>
    <?php if ($bookable): ?>
      <a class="btn btn-primary" href="<?= e($href) ?>" data-select-trip="<?= e($selection) ?>"><?= icon('calendar-check') ?>Reserve</a>
    <?php else: ?>
      <button class="btn btn-light" type="button" disabled><?= icon('slash-circle') ?>Unavailable</button>
    <?php endif ?>
  </div>
</article>
