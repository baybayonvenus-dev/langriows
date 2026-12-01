<?php /** @var ?array $stats */ ?>

<!-- 1. Header -->
<section class="page-hero">
  <?= hero_img('page-about') ?>
  <div class="container">
    <div class="d-flex align-items-center gap-3">
      <span class="icon-tile icon-tile-lg"><?= icon('info-circle') ?></span>
      <div>
        <h1 class="mb-0">About SakayCaluya</h1>
        <p class="mb-0">Linking Caluya's islands to Panay and Boracay.</p>
      </div>
    </div>
  </div>
  <?= wave() ?>
</section>

<!-- 2. Story + numbers -->
<section class="section pt-5">
  <div class="container">
    <div class="row g-5 align-items-center">
      <div class="col-lg-6"><?= photo('story-aerial.webp', 'Aerial view of a Caluya harbor with boats', 800, 600, 'rounded-photo') ?></div>
      <div class="col-lg-6">
        <?= section_head('compass', 'Our story', 'No more guessing at the port', '', false) ?>
        <p class="text-muted">Passengers used to line up without knowing if a seat was left. Now every trip, seat and fare is online.</p>
        <ul class="check-list">
          <li><?= icon('check-circle-fill') ?>Live seat count, every trip</li>
          <li><?= icon('check-circle-fill') ?>Reserve online, pay cash after scanning</li>
          <li><?= icon('check-circle-fill') ?>Digital Coast Guard manifest</li>
        </ul>
        <?php if ($stats): ?>
          <div class="stat-row mt-4">
            <div class="stat-mini"><?= icon('signpost-split') ?><strong><?= (int) $stats['routes'] ?></strong><span>Routes</span></div>
            <div class="stat-mini"><?= icon('life-preserver') ?><strong><?= (int) $stats['boats'] ?></strong><span>Boats</span></div>
            <div class="stat-mini"><?= icon('calendar-week') ?><strong><?= (int) $stats['trips_week'] ?></strong><span>Trips / week</span></div>
            <div class="stat-mini"><?= icon('people') ?><strong><?= number_format((int) $stats['seats_week']) ?></strong><span>Seats / week</span></div>
          </div>
        <?php endif ?>
      </div>
    </div>
  </div>
</section>

<!-- 3. Mission in pictures -->
<section class="section section-alt">
  <div class="container">
    <?= section_head('bullseye', 'What we do', 'Three promises to every passenger') ?>
    <div class="row g-4">
      <?php foreach ([
          ['feature-eticket.webp', 'phone', 'Book from anywhere', 'Your seat is ready before you leave home.'],
          ['feature-scan.webp', 'qr-code-scan', 'Board in seconds', 'A quick QR scan at the gangway.'],
          ['feature-port.webp', 'heart', 'Care at the port', 'Staff help families and seniors aboard.'],
      ] as [$img, $ic, $h, $p]): ?>
        <div class="col-md-4">
          <div class="card-sc step-card hover-lift">
            <div class="position-relative"><?= photo($img, $h, 800, 436) ?><span class="step-badge"><?= icon($ic) ?></span></div>
            <div class="body"><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 4. Safety -->
<section class="section" id="safety">
  <div class="container">
    <div class="row g-5 align-items-center">
      <div class="col-lg-6 order-lg-2"><?= photo('feature-crew.webp', 'Crew member helping a senior passenger', 800, 436, 'rounded-photo') ?></div>
      <div class="col-lg-6">
        <?= section_head('shield-check', 'Safety', 'Safety comes first', '', false) ?>
        <div class="row g-3">
          <?php foreach ([
              ['clipboard-check', 'blue', 'Full manifest', 'Every passenger listed.'],
              ['people', 'green', 'Never overloaded', 'Seats capped by MARINA.'],
              ['cloud-sun', 'amber', 'Weather watched', 'Trips stop when told.'],
              ['life-preserver', 'violet', 'Life vests', 'One for everyone.'],
          ] as [$ic, $tone, $h, $p]): ?>
            <div class="col-sm-6"><div class="tip"><span class="icon-tile tone-<?= $tone ?>"><?= icon($ic) ?></span><div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div></div></div>
          <?php endforeach ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 5. Explore Caluya -->
<section class="section section-alt" id="explore">
  <div class="container">
    <?= section_head('tree', 'Explore', 'Explore Caluya', 'White sand, clear water, quiet islands.') ?>
    <div class="row g-4">
      <?php foreach ([
          ['caluya', 'Caluya Island', 'Town and main port', 'house-door'],
          ['semirara', 'Semirara', 'Long beaches', 'sun'],
          ['sibolo', 'Sibolo', 'Clear reefs', 'water'],
          ['panagatan', 'Panagatan Cays', 'Tiny sandbars', 'stars'],
      ] as [$file, $name, $line, $ic]): ?>
        <div class="col-6 col-lg-3">
          <div class="island-card">
            <?= photo("island-{$file}.webp", $name, 640, 480) ?>
            <div class="island-text"><?= icon($ic) ?><div><strong><?= e($name) ?></strong><span><?= e($line) ?></span></div></div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>
