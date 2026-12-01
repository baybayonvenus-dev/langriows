<?php
$user = current_user();
$newMessages = is_admin($user) ? (int) try_db(fn() => q("select count(*) from app.contact_messages where status = 'new'")->fetchColumn(), 0) : 0;
$badgeFor = ['/admin/messages' => $newMessages];
$logoutForm = '<form method="post" action="/admin/logout" data-confirm="You will be signed out of the admin panel." data-confirm-title="Sign out?" data-confirm-ok="Sign out">'
    . csrf_field() . '<button class="dropdown-item text-danger" type="submit">' . icon('box-arrow-right') . ' Sign out</button></form>';
?>
<!doctype html>
<html lang="en">
<head>
<?php require ROOT . '/views/partials/head.php'; ?>
</head>
<body class="admin">
<a class="skip-link" href="#main">Skip to content</a>
<div class="a-layout" id="adminLayout">
  <aside class="a-sidebar" id="adminSidebar" aria-label="Admin menu">
    <div class="a-sidebar-head">
      <a class="a-brand" href="/admin"><?= logo_svg(38) ?><span><strong>SakayCaluya</strong><small>Port Operations</small></span></a>
      <button class="a-collapse" type="button" data-admin-collapse aria-label="Collapse menu"><?= icon('chevron-double-left') ?></button>
      <button class="a-close" type="button" data-admin-close aria-label="Close menu"><?= icon('x-lg') ?></button>
    </div>
    <nav class="a-nav">
      <?php foreach (ADMIN_NAV as $group => $items):
          $visible = array_filter($items, fn($i) => $i[3] === 'staff' || is_admin($user));
          if (!$visible) continue; ?>
        <div class="a-group">
          <div class="a-group-title"><?= e($group) ?></div>
          <?php foreach ($visible as [$href, $ic, $label]): $on = nav_active($href, $href === '/admin'); ?>
            <a class="a-link<?= $on ?>" href="<?= $href ?>" title="<?= e($label) ?>"<?= $on ? ' aria-current="page"' : '' ?>>
              <?= icon($ic, 'a-icon') ?><span class="a-label"><?= e($label) ?></span>
              <?php if (($badgeFor[$href] ?? 0) > 0): ?><span class="a-badge"><?= $badgeFor[$href] ?></span><?php endif ?>
            </a>
          <?php endforeach ?>
        </div>
      <?php endforeach ?>
    </nav>
    <div class="a-profile dropup">
      <button class="a-profile-card" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="a-avatar"><?= e(initials($user['full_name'] ?: $user['email'])) ?></span>
        <span class="a-profile-info"><strong><?= e($user['full_name'] ?: $user['email']) ?></strong><small><?= icon(is_admin($user) ? 'shield-check' : 'person-badge') ?> <?= e(ucfirst($user['role'])) ?></small></span>
        <?= icon('chevron-up', 'a-chev') ?>
      </button>
      <div class="dropdown-menu">
        <a class="dropdown-item" href="/"><?= icon('globe2') ?> Public site</a>
        <div class="dropdown-divider"></div>
        <?= $logoutForm ?>
      </div>
    </div>
  </aside>
  <div class="a-overlay" data-admin-close></div>

  <div class="a-main">
    <header class="a-header">
      <button class="a-menu" type="button" data-admin-open aria-label="Open menu"><?= icon('list') ?></button>
      <span class="a-header-icon"><?= icon($pageIcon ?? 'grid-1x2') ?></span>
      <h1 class="a-header-title"><?= e($title ?? 'Dashboard') ?></h1>
      <div class="a-header-right">
        <span class="a-chip d-none d-md-inline-flex"><?= icon('geo-alt-fill') ?>Caluya Port</span>
        <span class="a-chip a-chip-muted d-none d-lg-inline-flex"><?= icon('clock') ?><?= date('D, M j · g:i A') ?></span>
        <a class="a-icon-btn" href="/admin/trips" title="Check-in" aria-label="Check-in"><?= icon('qr-code-scan') ?></a>
      </div>
    </header>
    <main id="main" class="a-content">
      <?= $content ?>
    </main>
  </div>
</div>

<?php require ROOT . '/views/partials/feedback.php'; ?>
<?php require ROOT . '/views/partials/scripts.php'; ?>
</body>
</html>
