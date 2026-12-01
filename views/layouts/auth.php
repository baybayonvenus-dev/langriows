<!doctype html>
<html lang="en">
<head>
<?php require ROOT . '/views/partials/head.php'; ?>
</head>
<body class="auth<?= !empty($staffAuth) ? ' auth-staff' : '' ?>">
<main class="auth-card">
  <a class="auth-back" href="/"><?= icon('arrow-left') ?>Home</a>
  <a class="brand mb-4" href="/" aria-label="SakayCaluya home"><?= logo_svg(40) ?><span class="brand-word">Sakay<span>Caluya</span></span></a>
  <?= $content ?>
</main>
<?php require ROOT . '/views/partials/feedback.php'; ?>
<?php require ROOT . '/views/partials/scripts.php'; ?>
</body>
</html>
