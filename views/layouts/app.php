<?php
$user = current_user();
$unread = unread_count($user['id']);
$nav = [  // [href, icon, label, exact match]
    ['/me', 'grid-1x2', 'Dashboard', true],
    ['/me/book', 'calendar-plus', 'Book a Trip', false],
    ['/me/reservations', 'ticket-perforated', 'My Bookings', false],
    ['/me/notifications', 'bell', 'Notifications', false],
    ['/me/profile', 'person-circle', 'Profile', false],
    ['/me/help', 'question-circle', 'Help', false],
];
foreach ($nav as [$href, $ic, , $exact]) {
    if (nav_active($href, $exact)) $pageIcon ??= $ic;
}
$tabs = [['/me', 'house', 'Home', true], ['/me/book', 'calendar-plus', 'Book', false], ['/me/reservations', 'ticket-perforated', 'Bookings', false], ['/me/profile', 'person-circle', 'Profile', false]];
$first = explode(' ', $user['full_name'] ?: 'Passenger')[0];
$logoutForm = static fn(string $class) => '<form method="post" action="/logout" data-confirm="You will need to log in again to see your bookings." data-confirm-title="Log out?" data-confirm-ok="Log out">'
    . csrf_field() . '<button class="' . $class . '" type="submit">' . icon('box-arrow-right') . '<span>Log out</span></button></form>';
?>
<!doctype html>
<html lang="en">
<head>
<?php require ROOT . '/views/partials/head.php'; ?>
</head>
<body class="app">
<a class="skip-link" href="#main">Skip to content</a>

<aside class="u-sidebar" aria-label="Passenger menu">
  <a class="brand" href="/"><?= logo_svg(40) ?><span class="brand-word">Sakay<span>Caluya</span></span></a>
  <div class="u-user">
    <span class="avatar avatar-md"><?= e(initials($user['full_name'] ?: $user['email'])) ?></span>
    <div class="min-w-0">
      <div class="fw-bold text-truncate"><?= e($user['full_name'] ?: 'Passenger') ?></div>
      <div class="small text-muted"><?= icon('patch-check-fill', 'text-primary') ?> Passenger</div>
    </div>
  </div>
  <nav class="u-nav">
    <?php foreach ($nav as [$href, $ic, $label, $exact]): $on = nav_active($href, $exact); ?>
      <a href="<?= $href ?>" class="<?= trim($on) ?>"<?= $on ? ' aria-current="page"' : '' ?>>
        <?= icon($ic) ?><span><?= e($label) ?></span>
        <?php if ($href === '/me/notifications' && $unread): ?><span class="u-badge"><?= $unread ?></span><?php endif ?>
      </a>
    <?php endforeach ?>
  </nav>
  <?php if (!str_starts_with(path(), '/me/book')): ?><a class="u-cta" href="/me/book"><?= icon('ticket-perforated') ?><span>Where to next?</span><strong>Book a trip <?= icon('arrow-right') ?></strong></a><?php endif ?>
  <div class="u-nav mt-2"><?= $logoutForm('') ?></div>
</aside>

<div class="u-main">
  <header class="u-topbar">
    <a class="brand topbar-brand" href="/me"><?= logo_svg(34) ?><span class="brand-word">Sakay<span>Caluya</span></span></a>
    <div class="u-topbar-title">
      <span class="icon-tile icon-tile-sm"><?= icon($pageIcon ?? 'grid-1x2') ?></span>
      <span><?= e($title ?? 'Dashboard') ?></span>
    </div>
    <div class="ms-auto d-flex align-items-center gap-2">
      <a class="icon-btn" href="/" title="Public site" aria-label="Public site"><?= icon('globe2') ?></a>
      <a class="icon-btn" href="/me/notifications" title="Notifications" aria-label="Notifications<?= $unread ? ", {$unread} unread" : '' ?>">
        <?= icon('bell') ?><?php if ($unread): ?><span class="dot-badge"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif ?>
      </a>
      <div class="dropdown">
        <button class="avatar-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
          <span class="avatar avatar-sm"><?= e(initials($user['full_name'] ?: $user['email'])) ?></span>
          <span class="d-none d-sm-inline fw-semibold"><?= e($first) ?></span><?= icon('chevron-down', 'small') ?>
        </button>
        <div class="dropdown-menu dropdown-menu-end">
          <div class="px-3 py-2">
            <div class="fw-bold"><?= e($user['full_name'] ?: 'Passenger') ?></div>
            <div class="small text-muted"><?= e($user['email']) ?></div>
          </div>
          <div class="dropdown-divider"></div>
          <a class="dropdown-item" href="/me/notifications"><?= icon('bell') ?>Notifications<?= $unread ? " ({$unread})" : '' ?></a>
          <a class="dropdown-item" href="/me/help"><?= icon('question-circle') ?>Help</a>
          <a class="dropdown-item" href="/me/profile"><?= icon('person-circle') ?>Profile</a>
          <div class="dropdown-divider"></div>
          <?= $logoutForm('dropdown-item text-danger') ?>
        </div>
      </div>
    </div>
  </header>

  <main id="main" class="u-content">
    <?= $content ?>
  </main>
</div>

<nav class="tabbar" aria-label="App">
  <?php foreach ($tabs as [$href, $ic, $label, $exact]): $on = nav_active($href, $exact); ?>
    <a href="<?= $href ?>" class="<?= trim($on) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
  <?php endforeach ?>
</nav>

<?php require ROOT . '/views/partials/feedback.php'; ?>
<?php require ROOT . '/views/partials/scripts.php'; ?>
</body>
</html>
