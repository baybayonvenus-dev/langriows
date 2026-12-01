<?php /** schedule_data() vars + $base */
$cancelHours = (int) $settings['cancel_cutoff_hours'];
$cancelFee = (int) $settings['cancel_fee_percent'];
?>

<!-- 1. Header -->
<section class="page-hero">
  <?= hero_img('page-schedules') ?>
  <div class="container">
    <div class="d-flex align-items-center gap-3">
      <span class="icon-tile icon-tile-lg"><?= icon('calendar3') ?></span>
      <div>
        <h1 class="mb-0">Available Boat Trips</h1>
        <p class="mb-0">Pick a trip. Book in minutes.</p>
      </div>
    </div>
  </div>
  <?= wave() ?>
</section>

<!-- 2. Search, dates, trips -->
<section class="pb-5">
  <div class="container overlap">
    <?php require ROOT . '/views/partials/trip-search.php'; ?>
  </div>
</section>

<!-- 3. Fare guide -->
<section class="section section-alt">
  <div class="container">
    <?= section_head('tags', 'Fares', 'Fare guide', 'Discounts by law. Staff check IDs at boarding.') ?>
    <div class="fare-grid">
      <?php foreach ($fares as $f):
          $pct = (float) $f['discount_percent'];
          $ic = ['regular' => 'person', 'student' => 'mortarboard', 'senior' => 'person-heart', 'pwd' => 'universal-access', 'child' => 'balloon', 'infant' => 'emoji-smile'][$f['code']] ?? 'person'; ?>
        <div class="card-sc card-pad fare-card">
          <span class="icon-tile <?= $pct > 0 ? 'tone-green' : '' ?>"><?= icon($ic) ?></span>
          <div class="min-w-0">
            <h3 class="h6 fw-bold mb-1"><?= e($f['label']) ?></h3>
            <div class="d-flex flex-wrap gap-1">
              <?= pill($pct > 0 ? 'green' : 'grey', $pct >= 100 ? 'Free' : ($pct > 0 ? rtrim(rtrim($f['discount_percent'], '0'), '.') . '% off' : 'Full fare'), $pct > 0 ? 'percent' : null) ?>
              <?php if ($f['requires_id']): ?><?= pill('blue', 'ID', 'person-vcard') ?><?php endif ?>
              <?php if ($f['min_age'] !== null || $f['max_age'] !== null): ?>
                <?= pill('violet', $f['max_age'] === null ? "{$f['min_age']}+" : ($f['min_age'] ?? 0) . "-{$f['max_age']} yrs", 'calendar-heart') ?>
              <?php endif ?>
            </div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 4. Before you travel -->
<section class="section">
  <div class="container">
    <?= section_head('suitcase2', 'Checklist', 'Before you travel') ?>
    <div class="row g-4 align-items-center">
      <div class="col-lg-5"><?= photo('feature-boarding.webp', 'Passengers boarding a fastcraft at the pier', 800, 447, 'rounded-photo') ?></div>
      <div class="col-lg-7">
        <div class="row g-3">
          <?php foreach ([
              ['alarm', 'blue', 'Arrive 45 min early', 'Check-in closes at boarding.'],
              ['person-vcard', 'green', 'Bring your ID', 'For discounts and the manifest.'],
              ['qr-code', 'violet', 'Save your QR', 'Screenshot it for weak signal.'],
              ['cloud-lightning-rain', 'amber', 'Watch the weather', 'Coast Guard can stop trips.'],
          ] as [$ic, $tone, $h, $p]): ?>
            <div class="col-sm-6">
              <div class="tip">
                <span class="icon-tile tone-<?= $tone ?>"><?= icon($ic) ?></span>
                <div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
              </div>
            </div>
          <?php endforeach ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 5. FAQ -->
<section class="section section-alt">
  <div class="container narrow">
    <?= section_head('question-circle', 'FAQ', 'Booking questions') ?>
    <div class="accordion faq" id="faqSchedules">
      <?php foreach ([
          ['door-closed', 'When does online booking close?', "{$settings['online_cutoff_minutes']} minutes before departure. After that, buy at the port counter if seats are left."],
          ['qr-code', 'When do I pay?', 'Your reservation stays active until you cancel or the trip departs. Show your QR to the collector, then pay cash before check-in.'],
          ['x-circle', 'Can I cancel?', 'Yes, in My Bookings, but only within 15 minutes after you book. An unpaid reservation has no charge to refund.'],
          ['cloud-lightning-rain', 'Trip cancelled for weather?', 'Your reservation is cancelled and you get a notification. Any collected fare is refunded.'],
          ['emoji-smile', 'Do infants need a ticket?', 'Yes. Infants ride free but must be listed on the manifest.'],
      ] as $i => [$ic, $q, $a]): ?>
        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button<?= $i ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#fs<?= $i ?>"
                    aria-expanded="<?= $i ? 'false' : 'true' ?>" aria-controls="fs<?= $i ?>"><?= icon($ic, 'me-2 text-primary') ?><?= e($q) ?></button>
          </h3>
          <div id="fs<?= $i ?>" class="accordion-collapse collapse<?= $i ? '' : ' show' ?>" data-bs-parent="#faqSchedules">
            <div class="accordion-body"><?= e($a) ?></div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>
