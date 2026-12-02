<?php /** @var array $ports @var array $routes @var array $boats @var array $advisories */ ?>

<?php foreach ($advisories as $a): ?>
  <div class="advisory advisory-<?= e($a['level']) ?>"><div class="container"><?= icon($a['level'] === 'info' ? 'info-circle-fill' : 'exclamation-triangle-fill') ?><strong><?= e($a['title']) ?></strong><span><?= e($a['body']) ?></span></div></div>
<?php endforeach ?>

<!-- 1. Hero + trip search -->
<section class="hero">
  <?= hero_img('hero') ?>
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <div class="hero-tags mb-3"><span><?= icon('ticket-perforated') ?>Book</span><span><?= icon('water') ?>Travel</span><span><?= icon('compass') ?>Explore Caluya</span></div>
        <h1>Sail the islands of Caluya</h1>
        <p class="lead mt-3 mb-4">Book your seat online. Board with a QR ticket.</p>
        <div class="d-flex flex-wrap gap-2">
          <a class="btn btn-light btn-lg text-primary" href="/schedules"><?= icon('calendar-check') ?>Reserve a trip</a>
          <a class="btn btn-ghost btn-lg" href="/fleet"><?= icon('life-preserver') ?>See the fleet</a>
        </div>
        <div class="hero-trust mt-4">
          <span><?= icon('shield-check') ?>Coast Guard manifest</span>
          <span><?= icon('wallet2') ?>Reserve now · pay in person</span>
          <span><?= icon('people') ?>No overbooking</span>
        </div>
      </div>
      <div class="col-lg-5 offset-lg-1">
        <?php if ($ports): ?>
          <?php $origins = array_flip(array_column($pairs, 0)); $dests = array_flip(array_column($pairs, 1));
                $firstDay = $pairs ? min(array_column($pairs, 2)) : date('Y-m-d'); // only ports and days with trips: every search has results ?>
          <form class="search-card" action="/schedules" method="get" data-routes="<?= e(json_encode($pairs)) ?>">
            <h2 class="h5 fw-bold mb-3"><?= icon('search', 'text-primary me-2') ?>Find a trip</h2>
            <div class="row g-3">
              <div class="col-6">
                <label class="form-label" for="from"><?= icon('geo-alt') ?> From</label>
                <select class="form-select" id="from" name="from">
                  <option value="">Any port</option>
                  <?php foreach ($ports as $p): if (!isset($origins[$p['id']])) continue; ?>
                    <option value="<?= (int) $p['id'] ?>"<?= $p['name'] === 'Caluya' ? ' selected' : '' ?>><?= e($p['name']) ?></option>
                  <?php endforeach ?>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label" for="to"><?= icon('pin-map') ?> To</label>
                <select class="form-select" id="to" name="to">
                  <option value="">Any port</option>
                  <?php foreach ($ports as $p): if (!isset($dests[$p['id']])) continue; ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach ?>
                </select>
              </div>
              <div class="col-7">
                <label class="form-label" for="date"><?= icon('calendar-event') ?> Date</label>
                <input class="form-control" type="date" id="date" name="date" value="<?= e($firstDay) ?>" min="<?= e($firstDay) ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>">
              </div>
              <div class="col-5">
                <label class="form-label" for="pax"><?= icon('people') ?> Pax</label>
                <select class="form-select" id="pax" name="pax">
                  <?php for ($i = 1; $i <= 10; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor ?>
                </select>
              </div>
              <div class="col-12">
                <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('search') ?>Search trips</button>
              </div>
            </div>
          </form>
        <?php endif ?>
      </div>
    </div>
  </div>
  <?= wave() ?>
</section>

<!-- 2. Features -->
<section class="feature-strip" aria-label="Why book with us">
  <div class="container">
    <div class="feature-grid">
      <a class="feature" href="/schedules"><span class="icon-tile icon-tile-lg"><?= icon('calendar3') ?></span><h3>Live schedules</h3><p>Seats left, every trip</p></a>
      <a class="feature" href="/schedules"><span class="icon-tile icon-tile-lg tone-green"><?= icon('phone') ?></span><h3>Book online</h3><p>QR ticket ready immediately</p></a>
      <a class="feature" href="/about#safety"><span class="icon-tile icon-tile-lg tone-amber"><?= icon('shield-check') ?></span><h3>Safe &amp; legal</h3><p>Coast Guard manifest</p></a>
      <a class="feature" href="/about#explore"><span class="icon-tile icon-tile-lg tone-violet"><?= icon('tree') ?></span><h3>Explore Caluya</h3><p>Islands worth the trip</p></a>
    </div>
  </div>
</section>

<!-- 3. Popular routes -->
<section class="section">
  <div class="container">
    <?= section_head('signpost-split', 'Routes', 'Popular routes from Caluya') ?>
    <?php if ($routes): ?>
      <div class="row g-4">
        <?php foreach ($routes as $r): ?>
          <div class="col-sm-6 col-lg-4">
            <a class="card-sc route-card hover-lift" href="/schedules?from=<?= (int) $r['origin_port_id'] ?>&to=<?= (int) $r['destination_port_id'] ?>">
              <div class="position-relative">
                <?= photo(route_photo($r['destination']), "Boat to {$r['destination']}", 640, 400) ?>
                <span class="photo-badge"><?= icon('clock') ?><?= e(duration((int) $r['duration_minutes'])) ?></span>
              </div>
              <div class="body">
                <div class="route-title"><?= e($r['origin']) ?> <?= icon('arrow-right') ?> <?= e($r['destination']) ?></div>
                <div class="meta">
                  <?php if ($r['via']): ?><span><?= icon('signpost') ?>via <?= e($r['via']) ?></span><?php endif ?>
                  <span><?= icon('calendar-event') ?><?= $r['next_departure'] ? e(ph_time($r['next_departure'], 'M j, g:i A')) : 'No trips yet' ?></span>
                </div>
                <div class="d-flex align-items-center justify-content-between mt-auto pt-2">
                  <div class="price"><?= money($r['base_fare_centavos']) ?><small>/pax</small></div>
                  <span class="go-arrow"><?= icon('arrow-right') ?></span>
                </div>
              </div>
            </a>
          </div>
        <?php endforeach ?>
      </div>
    <?php else: ?>
      <div class="card-sc empty">
        <span class="icon-tile icon-tile-lg"><?= icon('water') ?></span>
        <h2>Routes not loading</h2>
        <p>Please check the schedule page.</p>
        <a class="btn btn-primary" href="/schedules"><?= icon('calendar3') ?>Schedules</a>
      </div>
    <?php endif ?>
  </div>
</section>

<!-- 4. How it works (with real moments from the port) -->
<section class="section section-alt">
  <div class="container">
    <?= section_head('lightning-charge', 'How it works', 'From your phone to the boat') ?>
    <div class="row g-4">
      <?php foreach ([
          ['feature-hub.webp', 'search', 'Pick a trip', 'Route, date, passengers.'],
          ['feature-deck.webp', 'people', 'Add passengers', 'Names and fare type.'],
          ['feature-eticket.webp', 'wallet2', 'Pay the collector', 'Scan your QR, then pay cash.'],
          ['feature-checkin.webp', 'qr-code-scan', 'Board with QR', 'Staff scan, you sail.'],
      ] as $i => [$img, $ic, $h, $p]): ?>
        <div class="col-sm-6 col-lg-3">
          <div class="card-sc step-card hover-lift">
            <div class="position-relative">
              <?= photo($img, $h, 800, 436) ?>
              <span class="step-badge"><?= icon($ic) ?></span>
            </div>
            <div class="body">
              <span class="step-no">Step <?= $i + 1 ?></span>
              <h3><?= e($h) ?></h3>
              <p><?= e($p) ?></p>
            </div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 5. Fleet teaser + call to action -->
<section class="section">
  <div class="container">
    <div class="d-flex align-items-end justify-content-between flex-wrap gap-3 mb-4">
      <?= section_head('life-preserver', 'Fleet', 'Ride with our boats', '', false) ?>
      <a class="btn btn-outline-primary mb-4" href="/fleet"><?= icon('grid-3x3-gap') ?>All boats</a>
    </div>
    <div class="row g-4 mb-5">
      <?php foreach ($boats as $b): ?>
        <div class="col-md-4">
          <a class="card-sc boat-card hover-lift" href="/fleet">
            <?= photo($b['photo_path'], $b['name'], 800, 450) ?>
            <div class="body">
              <h3><?= e($b['name']) ?></h3>
              <div class="meta"><span><?= icon('people') ?><?= (int) $b['passenger_capacity'] ?> seats</span><span><?= icon('tag') ?><?= e(BOAT_TYPES[$b['type']] ?? ucfirst($b['type'])) ?></span></div>
              <?= amenity_icons($b['amenities']) ?>
            </div>
          </a>
        </div>
      <?php endforeach ?>
    </div>
    <div class="cta-band has-photo">
      <img class="cta-img" src="<?= img_url('page-about-768.webp') ?>" alt="" width="768" height="432" loading="lazy" decoding="async">
      <div class="row align-items-center g-4 position-relative">
        <div class="col-lg-7">
          <h2>Ready to sail?</h2>
          <p class="mb-4">Students, seniors and PWDs get 20% off. Bring a valid ID.</p>
          <div class="d-flex flex-wrap gap-2">
            <span class="discount-chip"><?= icon('mortarboard') ?>Student 20%</span>
            <span class="discount-chip"><?= icon('person-heart') ?>Senior 20%</span>
            <span class="discount-chip"><?= icon('universal-access') ?>PWD 20%</span>
          </div>
        </div>
        <div class="col-lg-5 text-lg-end">
          <a class="btn btn-light btn-lg text-primary" href="/schedules"><?= icon('calendar-check') ?>Book today's trip</a>
        </div>
      </div>
    </div>
  </div>
</section>
