<?php
$user = current_user();
$homeFor = $user && in_array($user['role'], ['staff', 'admin'], true) ? '/admin' : '/me';
$nav = [['/', 'house', 'Home'], ['/schedules', 'calendar3', 'Schedules'], ['/fleet', 'life-preserver', 'Fleet'], ['/about', 'info-circle', 'About'], ['/contact', 'telephone', 'Contact']];
?>
<!doctype html>
<html lang="en">
<head>
<?php require ROOT . '/views/partials/head.php'; ?>
</head>
<body class="public">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
  <nav class="navbar navbar-expand-lg" aria-label="Main">
    <div class="container">
      <a class="brand" href="/" aria-label="SakayCaluya home">
        <?= logo_svg(44) ?><span class="brand-word">Sakay<span>Caluya</span></span>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav"
              aria-controls="siteNav" aria-expanded="false" aria-label="Open menu">
        <?= icon('list') ?>
      </button>
      <div class="collapse navbar-collapse" id="siteNav">
        <ul class="navbar-nav site-nav mx-lg-auto">
          <?php foreach ($nav as [$href, $ic, $label]): ?>
            <li class="nav-item"><a class="nav-link<?= nav_active($href) ?>" href="<?= $href ?>"<?= nav_active($href) ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?></a></li>
          <?php endforeach ?>
        </ul>
        <div class="nav-actions">
          <?php if ($user): ?>
            <a class="btn btn-primary" href="<?= $homeFor ?>"><?= icon('speedometer2') ?><?= $homeFor === '/admin' ? 'Admin' : 'My Account' ?></a>
          <?php else: ?>
            <a class="btn btn-outline-primary" href="/login"><?= icon('box-arrow-in-right') ?>Login</a>
            <a class="btn btn-primary" href="/register"><?= icon('person-plus') ?>Register</a>
          <?php endif ?>
        </div>
      </div>
    </div>
  </nav>
</header>

<main id="main">
  <?= $content ?>
</main>

<footer class="site-footer">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-4">
        <a class="brand mb-3" href="/"><?= logo_svg(40) ?><span class="brand-word">Sakay<span>Caluya</span></span></a>
        <p class="mb-3">Inter-island boat trips from Caluya, Antique.</p>
        <div class="footer-badges">
          <span><?= icon('qr-code') ?>E-ticket</span><span><?= icon('wallet2') ?>Pay in person</span><span><?= icon('shield-check') ?>Coast Guard</span>
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <h3>Explore</h3>
        <ul>
          <?php foreach (array_slice($nav, 1) as [$href, $ic, $label]): ?>
            <li><a href="<?= $href ?>"><?= icon($ic, 'me-2') ?><?= e($label) ?></a></li>
          <?php endforeach ?>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h3>Account</h3>
        <ul>
          <?php if ($user): ?>
            <li><a href="<?= $homeFor ?>"><?= icon('speedometer2', 'me-2') ?>Dashboard</a></li>
          <?php else: ?>
            <li><a href="/login"><?= icon('box-arrow-in-right', 'me-2') ?>Login</a></li>
            <li><a href="/register"><?= icon('person-plus', 'me-2') ?>Register</a></li>
          <?php endif ?>
          <li><a href="/admin/login"><?= icon('shield-lock', 'me-2') ?>Staff</a></li>
        </ul>
      </div>
      <div class="col-lg-4">
        <h3>Get in touch</h3>
        <ul>
          <li><?= icon('telephone', 'me-2') ?><?= e(CONTACT['phone']) ?></li>
          <li><?= icon('envelope', 'me-2') ?><?= e(CONTACT['email']) ?></li>
          <li><?= icon('geo-alt', 'me-2') ?><?= e(CONTACT['office']) ?></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">© <?= date('Y') ?> SakayCaluya · <?= icon('shield-check') ?> Coast Guard and MARINA compliant</div>
  </div>
</footer>

<?php require ROOT . '/views/partials/feedback.php'; ?>
<?php require ROOT . '/views/partials/scripts.php'; ?>
</body>
</html>
