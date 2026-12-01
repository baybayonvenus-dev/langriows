<?php /** @var array $errors @var array $old @var string $next */ ?>
<div class="staff-badge mb-3"><?= icon('shield-lock-fill') ?> Port staff &amp; admin</div>
<h1 class="h4 fw-bold mb-1">Operations sign in</h1>
<p class="text-muted mb-4"><?= icon('qr-code-scan') ?> Check-in, trips, fleet and reports.</p>

<?php if (isset($errors['form'])): ?>
  <div class="alert alert-danger d-flex gap-2" role="alert"><?= icon('exclamation-octagon') ?>
    <span><?= e($errors['form']) ?><?php if (!empty($errors['passenger'])): ?> <a href="/login" class="fw-semibold">Passenger login</a><?php endif ?></span>
  </div>
<?php endif ?>

<form method="post" action="/admin/login" novalidate data-check>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <div class="mb-3">
    <label class="form-label" for="email">Work email</label>
    <div class="input-icon"><?= icon('envelope') ?>
      <input class="form-control" id="email" name="email" type="email" autocomplete="username" placeholder="staff@sakaycaluya.ph" required value="<?= e($old['email'] ?? '') ?>" autofocus>
    </div>
  </div>
  <div class="mb-4">
    <label class="form-label" for="password">Password</label>
    <div class="pw-field input-icon"><?= icon('lock') ?>
      <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" placeholder="Your password" required>
      <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><?= icon('eye') ?></button>
    </div>
  </div>
  <button class="btn btn-dark-navy btn-lg w-100" type="submit"><?= icon('shield-check') ?>Sign in</button>
</form>
<p class="text-center small text-muted mt-4 mb-0">Passenger? <a href="/login" class="fw-semibold">Log in here</a></p>
