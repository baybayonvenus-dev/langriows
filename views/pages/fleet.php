<?php /** @var array $boats */
$types = array_count_values(array_column($boats, 'type'));
$seats = array_sum(array_column($boats, 'passenger_capacity'));
?>

<!-- 1. Header -->
<section class="page-hero">
  <?= hero_img('page-schedules') ?>
  <div class="container">
    <div class="d-flex align-items-center gap-3">
      <span class="icon-tile icon-tile-lg"><?= icon('life-preserver') ?></span>
      <div>
        <h1 class="mb-0">Our Fleet</h1>
        <p class="mb-0"><?= count($boats) ?> boats · <?= number_format($seats) ?> seats · one booking system</p>
      </div>
    </div>
  </div>
  <?= wave() ?>
</section>

<!-- 2. Boats with type filter -->
<section class="pb-5">
  <div class="container overlap">
    <div class="card-sc card-pad mb-4 d-flex flex-wrap align-items-center gap-2" role="group" aria-label="Filter boats">
      <button class="chip active" type="button" data-filter="all"><?= icon('grid-3x3-gap') ?>All<span class="count"><?= count($boats) ?></span></button>
      <?php foreach (BOAT_TYPES as $code => $label): if (empty($types[$code])) continue; ?>
        <button class="chip" type="button" data-filter="<?= e($code) ?>"><?= icon($code === 'motorbanca' ? 'tsunami' : 'lightning-charge') ?><?= e($label) ?><span class="count"><?= $types[$code] ?></span></button>
      <?php endforeach ?>
    </div>
    <?php if (!$boats): ?>
      <div class="card-sc empty"><span class="icon-tile icon-tile-lg"><?= icon('life-preserver') ?></span><h2>Fleet list unavailable</h2><p>Please check back soon.</p></div>
    <?php endif ?>
    <div class="row g-4">
      <?php foreach ($boats as $b): ?>
        <div class="col-sm-6 col-lg-4" data-type="<?= e($b['type']) ?>">
          <article class="card-sc boat-card hover-lift">
            <div class="position-relative">
              <?= photo($b['photo_path'], $b['name'], 800, 450) ?>
              <span class="photo-badge"><?= icon($b['type'] === 'motorbanca' ? 'tsunami' : 'lightning-charge') ?><?= e(BOAT_TYPES[$b['type']] ?? $b['type']) ?></span>
            </div>
            <div class="body">
              <h3><?= e($b['name']) ?></h3>
              <div class="boat-stats">
                <div><?= icon('people') ?><strong><?= (int) $b['passenger_capacity'] ?></strong><span>seats</span></div>
                <div><?= icon('arrow-repeat') ?><strong><?= (int) $b['daily_trips'] ?></strong><span>trips/day</span></div>
                <div><?= icon('patch-check') ?><strong>MARINA</strong><span><?= e($b['marina_reg_no']) ?></span></div>
              </div>
              <?= amenity_icons($b['amenities']) ?>
            </div>
          </article>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 3. Amenities legend -->
<section class="section section-alt">
  <div class="container">
    <?= section_head('stars', 'On board', 'What the icons mean') ?>
    <div class="amenity-legend">
      <?php foreach (AMENITIES as [$ic, $label]): ?>
        <div class="card-sc"><span class="icon-tile"><?= icon($ic) ?></span><strong><?= e($label) ?></strong></div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 4. Life on board -->
<section class="section">
  <div class="container">
    <?= section_head('camera', 'Life on board', 'Comfortable, crewed, counted') ?>
    <div class="row g-4">
      <?php foreach ([
          ['feature-onboard.webp', 'snow', 'Air-con cabins', 'Reclining seats on fastcrafts.'],
          ['feature-crew.webp', 'person-heart', 'Helpful crew', 'Priority boarding for seniors and PWDs.'],
          ['feature-deck.webp', 'sun', 'Open decks', 'Sea views on every route.'],
      ] as [$img, $ic, $h, $p]): ?>
        <div class="col-md-4">
          <div class="card-sc step-card">
            <div class="position-relative"><?= photo($img, $h, 800, 436) ?><span class="step-badge"><?= icon($ic) ?></span></div>
            <div class="body"><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 5. Call to action -->
<section class="section pt-0">
  <div class="container">
    <div class="cta-band has-photo">
      <img class="cta-img" src="<?= img_url('route-boracay.webp') ?>" alt="" width="800" height="450" loading="lazy" decoding="async">
      <div class="row align-items-center g-4 position-relative">
        <div class="col-lg-8">
          <h2>Pick your boat. Pick your seat.</h2>
          <p class="mb-0">Every trip shows its boat, seats left and fare.</p>
        </div>
        <div class="col-lg-4 text-lg-end"><a class="btn btn-light btn-lg text-primary" href="/schedules"><?= icon('calendar-check') ?>See trips</a></div>
      </div>
    </div>
  </div>
</section>
