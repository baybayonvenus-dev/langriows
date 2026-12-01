<?php /** @var array $ports @var array $errors @var array $old */ ?>

<!-- 1. Header -->
<section class="page-hero">
  <?= hero_img('page-contact') ?>
  <div class="container">
    <div class="d-flex align-items-center gap-3">
      <span class="icon-tile icon-tile-lg"><?= icon('headset') ?></span>
      <div>
        <h1 class="mb-0">Contact Us</h1>
        <p class="mb-0">Questions about a trip? We are here.</p>
      </div>
    </div>
  </div>
  <?= wave() ?>
</section>

<!-- 2. Contact cards -->
<div class="container overlap">
  <div class="row g-3">
    <?php foreach ([
        ['telephone', 'blue', 'Call or text', CONTACT['phone'], 'tel:' . preg_replace('/\D/', '', CONTACT['phone'])],
        ['envelope', 'green', 'Email', CONTACT['email'], 'mailto:' . CONTACT['email']],
        ['geo-alt', 'amber', 'Office', CONTACT['office'], null],
        ['clock', 'violet', 'Hours', CONTACT['hours'], null],
    ] as [$ic, $tone, $label, $value, $href]): ?>
      <div class="col-6 col-lg-3">
        <div class="card-sc card-pad h-100 contact-card">
          <span class="icon-tile tone-<?= $tone ?> mb-3"><?= icon($ic) ?></span>
          <div class="small text-muted fw-bold text-uppercase"><?= e($label) ?></div>
          <?php if ($href): ?><a class="fw-semibold text-break" href="<?= e($href) ?>"><?= e($value) ?></a>
          <?php else: ?><div class="fw-semibold"><?= e($value) ?></div><?php endif ?>
        </div>
      </div>
    <?php endforeach ?>
  </div>
</div>

<!-- 3. Message form + map -->
<section class="section" id="form">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-7">
        <form class="card-sc card-pad" method="post" action="/contact#form" novalidate>
          <?= csrf_field() ?>
          <h2 class="h5 fw-bold mb-1"><?= icon('chat-dots', 'text-primary me-2') ?>Send a message</h2>
          <p class="small text-muted mb-4"><?= icon('reply') ?> Reply within 1 business day</p>
          <?php require ROOT . '/views/partials/contact-fields.php'; ?>
        </form>
      </div>
      <div class="col-lg-5">
        <div class="map-embed card-sc">
          <iframe title="Map of Caluya, Antique" src="https://www.google.com/maps?q=Caluya,+Antique,+Philippines&z=11&output=embed" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 4. Port terminals -->
<section class="section section-alt">
  <div class="container">
    <?= section_head('signpost-2', 'Terminals', 'Where we sail from', 'Check-in opens 45 minutes before departure.') ?>
    <div class="row g-4 mb-4">
      <div class="col-md-6"><?= photo('feature-port.webp', 'Caluya Passenger Port entrance with staff helping a family', 800, 436, 'rounded-photo') ?></div>
      <div class="col-md-6"><?= photo('feature-hub.webp', 'SakayCaluya travel hub terminal at night', 800, 436, 'rounded-photo') ?></div>
    </div>
    <div class="row g-3">
      <?php foreach ($ports as $p): ?>
        <div class="col-6 col-lg-2">
          <div class="port-chip"><?= icon('geo-alt-fill') ?><div><strong><?= e($p['name']) ?></strong><span><?= e($p['island']) ?></span></div></div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>

<!-- 5. FAQ -->
<section class="section">
  <div class="container narrow">
    <?= section_head('question-circle', 'FAQ', 'Common questions') ?>
    <div class="accordion faq" id="faqContact">
      <?php foreach ([
          ['arrow-counterclockwise', 'How long does a refund take?', 'GCash and Maya: a few days. Cards: 5 to 10 business days.'],
          ['ticket-perforated', 'I lost my ticket.', 'Open My Bookings, or tell the counter your booking reference.'],
          ['arrow-left-right', 'Can I change my trip date?', 'Yes, once, to another trip on the same route, before the refund cutoff.'],
          ['people', 'Group or charter trips?', 'Send us a message with the date, route and number of passengers.'],
          ['lock', 'Is my data safe?', 'We use it only for your booking and the manifest (Data Privacy Act).'],
      ] as $i => [$ic, $q, $a]): ?>
        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button<?= $i ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#fc<?= $i ?>"
                    aria-expanded="<?= $i ? 'false' : 'true' ?>" aria-controls="fc<?= $i ?>"><?= icon($ic, 'me-2 text-primary') ?><?= e($q) ?></button>
          </h3>
          <div id="fc<?= $i ?>" class="accordion-collapse collapse<?= $i ? '' : ' show' ?>" data-bs-parent="#faqContact">
            <div class="accordion-body"><?= e($a) ?></div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </div>
</section>
