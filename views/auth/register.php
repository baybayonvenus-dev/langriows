<?php /** @var array $errors @var array $old */ ?>
<h1 class="h4 fw-bold mb-1">Create your account</h1>
<p class="text-muted mb-3">Book trips and keep all your tickets in one place.</p>

<?php if (isset($errors['form'])): ?>
  <div class="alert alert-danger d-flex gap-2" role="alert"><?= icon('exclamation-octagon') ?><span><?= e($errors['form']) ?></span></div>
<?php endif ?>

<form method="post" action="/register" novalidate data-check>
  <?= csrf_field() ?>
  <div class="auth-grid">
    <div class="field span-2">
      <label class="form-label" for="full_name">Full name</label>
      <div class="input-icon"><?= icon('person') ?>
        <input class="form-control<?= invalid($errors, 'full_name') ?>" id="full_name" name="full_name" autocomplete="name" placeholder="Juan Dela Cruz" required maxlength="100" value="<?= e($old['full_name'] ?? '') ?>">
      </div>
      <?= field_error($errors, 'full_name') ?>
    </div>
    <div class="field">
      <label class="form-label" for="email">Email</label>
      <div class="input-icon"><?= icon('envelope') ?>
        <input class="form-control<?= invalid($errors, 'email') ?>" id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required value="<?= e($old['email'] ?? '') ?>">
      </div>
      <?= field_error($errors, 'email') ?>
    </div>
    <div class="field">
      <label class="form-label" for="mobile">Mobile number</label>
      <div class="input-icon"><?= icon('phone') ?>
        <input class="form-control<?= invalid($errors, 'mobile') ?>" id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" placeholder="0917 123 4567" required value="<?= e($old['mobile'] ?? '') ?>">
      </div>
      <?= field_error($errors, 'mobile') ?>
    </div>
    <div class="field">
      <label class="form-label" for="password">Password</label>
      <div class="pw-field input-icon"><?= icon('lock') ?>
        <input class="form-control<?= invalid($errors, 'password') ?>" id="password" name="password" type="password" autocomplete="new-password" placeholder="8+ characters" required minlength="8" maxlength="72">
        <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><?= icon('eye') ?></button>
      </div>
      <?= field_error($errors, 'password') ?>
    </div>
    <div class="field">
      <label class="form-label" for="password_confirm">Confirm password</label>
      <div class="pw-field input-icon"><?= icon('lock') ?>
        <input class="form-control<?= invalid($errors, 'password_confirm') ?>" id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" placeholder="Type it again" required>
        <button class="pw-toggle" type="button" data-toggle-password="password_confirm" aria-label="Show password"><?= icon('eye') ?></button>
      </div>
      <?= field_error($errors, 'password_confirm') ?>
    </div>
    <div class="field span-2">
      <div class="auth-consent">
        <input class="form-check-input<?= invalid($errors, 'consent') ?>" type="checkbox" id="consent" name="consent" value="1" required data-msg="Please agree so we can process your bookings.">
        <label class="form-check-label" for="consent">I agree that SakayCaluya may use my details and my passengers' details for bookings and the Coast Guard manifest (Data Privacy Act of 2012).</label>
      </div>
      <?= field_error($errors, 'consent') ?>
    </div>
  </div>
  <button class="btn btn-primary btn-lg w-100 mt-3" type="submit"><?= icon('person-plus') ?>Create account</button>
</form>
<p class="text-center text-muted mt-3 mb-0">Have an account? <a href="/login" class="fw-semibold">Log in</a></p>
