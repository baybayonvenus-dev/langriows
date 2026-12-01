<?php /** @var array $errors @var array $old @var string $next */ ?>
<h1 class="h4 fw-bold mb-1">Welcome back</h1>
<p class="text-muted mb-4"><?= icon('ticket-perforated') ?> Log in to see your trips.</p>

<?php if (isset($errors['form'])): ?>
  <div class="alert alert-danger d-flex gap-2" role="alert"><?= icon('exclamation-octagon') ?><span><?= e($errors['form']) ?></span></div>
<?php endif ?>

<form method="post" action="/login" novalidate data-check>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <div class="mb-3">
    <label class="form-label" for="email">Email</label>
    <div class="input-icon"><?= icon('envelope') ?>
      <input class="form-control" id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required value="<?= e($old['email'] ?? '') ?>" autofocus>
    </div>
  </div>
  <div class="mb-2">
    <label class="form-label" for="password">Password</label>
    <div class="pw-field input-icon"><?= icon('lock') ?>
      <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" placeholder="Your password" required>
      <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><?= icon('eye') ?></button>
    </div>
  </div>
  <div class="text-end mb-4"><a class="small fw-semibold" href="/forgot"><?= icon('key') ?> Forgot password?</a></div>
  <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('box-arrow-in-right') ?>Log in</button>
</form>
<p class="text-center text-muted mt-4 mb-1">New here? <a href="/register" class="fw-semibold">Create an account</a></p>
<p class="text-center small mb-0"><a class="text-muted" href="/admin/login"><?= icon('shield-lock') ?> Port staff sign in</a></p>
