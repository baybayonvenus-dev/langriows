<?php /** @var array $errors */ ?>
<h1 class="h4 fw-bold mb-1">Set a new password</h1>
<p class="text-muted mb-4"><?= icon('shield-lock') ?> 8 characters or more.</p>
<form method="post" action="/reset-password" novalidate data-check>
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label" for="password">New password</label>
    <div class="pw-field input-icon"><?= icon('lock') ?>
      <input class="form-control<?= invalid($errors, 'password') ?>" id="password" name="password" type="password" autocomplete="new-password" placeholder="New password" required minlength="8" maxlength="72">
      <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><?= icon('eye') ?></button>
    </div>
    <?= field_error($errors, 'password') ?>
  </div>
  <div class="mb-4">
    <label class="form-label" for="password_confirm">Confirm</label>
    <div class="pw-field input-icon"><?= icon('lock') ?>
      <input class="form-control<?= invalid($errors, 'password_confirm') ?>" id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" placeholder="Type it again" required>
      <button class="pw-toggle" type="button" data-toggle-password="password_confirm" aria-label="Show password"><?= icon('eye') ?></button>
    </div>
    <?= field_error($errors, 'password_confirm') ?>
  </div>
  <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('check2-circle') ?>Save password</button>
</form>
