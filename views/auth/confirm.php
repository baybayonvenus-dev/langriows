<?php /** @var string $type @var string $hash @var string $error */
$reset = $type === 'recovery'; ?>
<div class="text-center">
  <span class="icon-tile icon-tile-lg <?= $error ? 'tone-red' : '' ?> mb-3"><?= icon($error ? 'x-octagon' : ($reset ? 'key' : 'patch-check')) ?></span>
  <h1 class="h4 fw-bold mb-2"><?= $error ? 'Link not valid' : ($reset ? 'Reset your password' : 'Confirm your email') ?></h1>
  <?php if ($error): ?>
    <p class="text-muted mb-4"><?= e($error) ?></p>
    <a class="btn btn-primary w-100" href="<?= $reset ? '/forgot' : '/login' ?>"><?= icon('arrow-repeat') ?>Start again</a>
  <?php else: ?>
    <p class="text-muted mb-4"><?= $reset ? 'Continue to choose a new password.' : 'One tap and your account is ready.' ?></p>
    <form method="post" action="/auth/confirm">
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <input type="hidden" name="token_hash" value="<?= e($hash) ?>">
      <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('check2-circle') ?><?= $reset ? 'Continue' : 'Confirm my email' ?></button>
    </form>
  <?php endif ?>
</div>
