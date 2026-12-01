<?php /** @var array $user @var array $rows @var string $q @var string $role @var array $counts */
$roleTone = ['passenger' => ['blue', 'person'], 'staff' => ['amber', 'person-badge'], 'admin' => ['violet', 'shield-check']]; ?>
<div class="a-toolbar">
  <div class="a-chips">
    <a class="chip<?= $role === '' ? ' active' : '' ?>" href="/admin/passengers"><?= icon('people') ?>All<span class="count"><?= array_sum($counts) ?></span></a>
    <?php foreach ($roleTone as $k => [, $ic]): ?>
      <a class="chip<?= $role === $k ? ' active' : '' ?>" href="/admin/passengers?role=<?= $k ?>"><?= icon($ic) ?><?= ucfirst($k) ?><span class="count"><?= (int) ($counts[$k] ?? 0) ?></span></a>
    <?php endforeach ?>
  </div>
  <form class="search-box" method="get" action="/admin/passengers" role="search">
    <input type="hidden" name="role" value="<?= e($role) ?>"><?= icon('search') ?>
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or mobile" aria-label="Search accounts">
  </form>
</div>
<section class="a-panel">
  <?php if (!$rows): ?><div class="a-empty"><?= icon('person-x') ?>No accounts match.</div><?php endif ?>
  <div class="a-table-wrap">
    <table class="a-table">
      <thead><tr><th>Account</th><th>Mobile</th><th>Trips</th><th>Joined</th><th>Role &amp; access</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $p): [$tone, $ic] = $roleTone[$p['role']]; $self = $p['id'] === $user['id']; ?>
          <tr>
            <td data-label="Account"><div class="who"><span class="avatar avatar-xs"><?= e(initials($p['full_name'] ?: $p['email'])) ?></span>
              <div><strong><?= e($p['full_name'] ?: '-') ?></strong><small><?= e($p['email']) ?> <?= $p['email_confirmed_at'] ? icon('patch-check-fill', 'text-primary') : icon('patch-exclamation', 'text-warning') ?></small></div></div></td>
            <td data-label="Mobile"><?= e($p['mobile'] ?: '-') ?></td>
            <td data-label="Trips"><?= icon('ticket-perforated') ?> <?= (int) $p['trips'] ?></td>
            <td data-label="Joined"><small class="text-muted"><?= e(ph_time($p['created_at'], 'M j, Y')) ?></small></td>
            <td data-label="Role">
              <?php if ($self): ?><?= pill($tone, ucfirst($p['role']) . ' (you)', $ic) ?>
              <?php else: ?>
                <form class="d-flex gap-2 align-items-center" method="post" action="/admin/passengers" data-confirm="Change access for <?= e($p['full_name'] ?: $p['email']) ?>?" data-confirm-title="Update account?" data-confirm-ok="Update">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($p['id']) ?>">
                  <select class="form-select form-select-sm w-auto" name="role" aria-label="Role"><?php foreach (array_keys($roleTone) as $r): ?><option value="<?= $r ?>"<?= $r === $p['role'] ? ' selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach ?></select>
                  <div class="form-check form-switch m-0" title="Active"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1"<?= $p['is_active'] ? ' checked' : '' ?> aria-label="Active"></div>
                  <button class="btn btn-sm btn-soft" type="submit" aria-label="Save"><?= icon('check2') ?></button>
                </form>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>
