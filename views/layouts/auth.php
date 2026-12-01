<!doctype html>
<html lang="en">
<head>
<?php require ROOT . '/views/partials/head.php'; ?>
</head>
<body class="auth<?= !empty($staffAuth) ? ' auth-staff' : '' ?>">
<div class="auth-shell">
  <aside class="auth-aside">
    <picture>
      <?php /* Photo panel shows from 992px up; this blank source stops phones from downloading the photo. */ ?>
      <source media="(max-width: 991.98px)" srcset="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==">
      <img src="<?= img_url('hero.webp') ?>" width="1376" height="768" alt="Passenger boat arriving at an island port" decoding="async">
    </picture>
    <div class="auth-aside-card">
      <?php if (!empty($staffAuth)): ?>
        <h2>Port operations in one place.</h2>
        <ul>
          <li><span><?= icon('qr-code-scan') ?></span>QR check-in at the gate</li>
          <li><span><?= icon('list-check') ?></span>Live manifest per trip</li>
          <li><span><?= icon('bar-chart') ?></span>Daily sales reports</li>
        </ul>
      <?php else: ?>
        <h2>Island trips, booked in minutes.</h2>
        <ul>
          <li><span><?= icon('calendar-check') ?></span>Live seats and fares</li>
          <li><span><?= icon('qr-code') ?></span>QR e-ticket on your phone</li>
          <li><span><?= icon('wallet2') ?></span>Reserve online, pay the collector</li>
        </ul>
      <?php endif ?>
    </div>
  </aside>
  <main class="auth-card">
    <div class="auth-top">
      <a class="brand" href="/" aria-label="SakayCaluya home"><?= logo_svg(36) ?><span class="brand-word">Sakay<span>Caluya</span></span></a>
      <a class="auth-back" href="/"><?= icon('arrow-left') ?>Home</a>
    </div>
    <?= $content ?>
  </main>
</div>
<?php require ROOT . '/views/partials/feedback.php'; ?>
<?php require ROOT . '/views/partials/scripts.php'; ?>
</body>
</html>
