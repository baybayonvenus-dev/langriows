<?php /** @var string $email @var string $reason */ ?>
<div class="text-center">
  <span class="icon-tile icon-tile-lg tone-green mb-3"><?= icon('envelope-check') ?></span>
  <h1 class="h4 fw-bold mb-2">Check your email</h1>
  <p class="text-muted">
    <?php if (($reason ?? '') === 'reset'): ?>
      If <strong class="text-body"><?= e($email) ?></strong> has an account, a reset link is on its way.
    <?php else: ?>
      We sent a confirmation link to <strong class="text-body"><?= e($email) ?></strong>.
    <?php endif ?>
  </p>
  <p class="small text-muted mb-4"><?= icon('inbox') ?> Nothing after a few minutes? Check spam.</p>
  <a class="btn btn-outline-primary w-100" href="/login"><?= icon('box-arrow-in-right') ?>Go to login</a>
</div>
