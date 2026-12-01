<?php /** @var array $errors @var array $old @var array $settings */
$hideIdentity = true; ?>
<section class="u-hero u-hero-sm">
  <?= hero_img('page-help') ?>
  <div class="u-hero-body">
    <span class="u-hero-hi"><?= icon('headset') ?>Help center</span>
    <h1>How can we help?</h1>
  </div>
</section>

<div class="quick-grid quick-grid-lg mb-4">
  <a href="tel:<?= e(preg_replace('/\D/', '', CONTACT['phone'])) ?>"><span class="icon-tile"><?= icon('telephone') ?></span>Call</a>
  <a href="mailto:<?= e(CONTACT['email']) ?>"><span class="icon-tile tone-green"><?= icon('envelope') ?></span>Email</a>
  <a href="#message"><span class="icon-tile tone-amber"><?= icon('chat-dots') ?></span>Message</a>
  <a href="/me/reservations"><span class="icon-tile tone-violet"><?= icon('ticket-perforated') ?></span>Tickets</a>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <section class="card-sc card-pad h-100">
      <h2 class="panel-title"><?= icon('question-circle') ?>Quick answers</h2>
      <div class="accordion faq" id="faqHelp">
        <?php foreach ([
            ['qr-code', 'When do I pay?', 'Reserve online and get your QR immediately. The collector scans it, confirms cash received, then checks you in. There is no payment timer.'],
            ['door-closed', 'When does online booking close?', "{$settings['online_cutoff_minutes']} minutes before departure."],
            ['x-circle', 'Can I cancel my reservation?', 'Yes, in My Bookings, but only within 15 minutes after you book. After that the Cancel button is gone. If no fare was collected, there is nothing to refund.'],
            ['arrow-left-right', 'Change my trip?', 'Open the booking, then Move to another trip (once).'],
            ['qr-code', 'No signal at the port?', 'Screenshot your QR ticket, or tell staff your reference.'],
            ['cloud-lightning-rain', 'Trip cancelled for weather?', 'Your reservation is cancelled and you get a notification. Any collected fare is refunded.'],
        ] as $i => [$ic, $q, $a]): ?>
          <div class="accordion-item">
            <h3 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fh<?= $i ?>" aria-expanded="false" aria-controls="fh<?= $i ?>"><?= icon($ic, 'me-2 text-primary') ?><?= e($q) ?></button>
            </h3>
            <div id="fh<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#faqHelp"><div class="accordion-body"><?= e($a) ?></div></div>
          </div>
        <?php endforeach ?>
      </div>
    </section>
  </div>
  <div class="col-lg-6">
    <form class="card-sc card-pad" id="message" method="post" action="/me/help#message" novalidate>
      <?= csrf_field() ?>
      <h2 class="panel-title"><?= icon('chat-dots') ?>Message us</h2>
      <p class="small text-muted mb-3"><?= icon('reply') ?> Reply within 1 business day.</p>
      <?php require ROOT . '/views/partials/contact-fields.php'; ?>
    </form>
  </div>
</div>
