<?php /** @var string $email @var string $error */ ?>
<div class="text-center">
  <span class="icon-tile icon-tile-lg mb-3"><?= icon('shield-check') ?></span>
  <h1 class="h4 fw-bold mb-1">Enter your code</h1>
  <p class="text-muted mb-4">We sent a verification code to<br><strong class="text-body text-break"><?= e($email) ?></strong></p>
</div>

<?php if ($error): ?>
  <div class="alert alert-danger d-flex gap-2" role="alert"><?= icon('exclamation-octagon') ?><span><?= e($error) ?></span></div>
<?php endif ?>

<form method="post" action="/verify" novalidate data-check>
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="visually-hidden" for="code">Verification code</label>
    <input class="form-control otp-input<?= $error ? ' is-invalid' : '' ?>" id="code" name="code" type="text" inputmode="numeric"
           autocomplete="one-time-code" pattern="[0-9]{6,10}" minlength="6" placeholder="Code" required autofocus data-msg="Enter the full code from your email.">
  </div>
  <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('check2-circle') ?>Verify and continue</button>
</form>

<form method="post" action="/verify/resend" class="d-flex flex-wrap justify-content-center align-items-center gap-1 mt-4 small">
  <?= csrf_field() ?>
  <span class="text-muted"><?= icon('inbox') ?> No code? Check spam, or</span>
  <button class="btn btn-link btn-sm p-0 fw-semibold" type="submit">send a new one</button>
</form>
<p class="text-center small mb-0 mt-2"><a class="text-muted" href="/register">Wrong email? Start again</a></p>
