<?php /** @var int $status @var string $title @var string $text */ ?>
<section class="section">
  <div class="container narrow">
    <div class="card-sc empty">
      <span class="icon-tile icon-tile-lg <?= $status >= 500 ? 'tone-red' : 'tone-amber' ?>"><?= icon($status === 404 ? 'signpost' : 'exclamation-triangle') ?></span>
      <p class="small text-muted fw-semibold mb-1">Error <?= (int) $status ?></p>
      <h1 class="h3 fw-bold"><?= e($title) ?></h1>
      <p><?= e($text) ?></p>
      <div class="d-flex gap-2 justify-content-center flex-wrap">
        <a class="btn btn-primary" href="/"><?= icon('house') ?>Go home</a>
        <a class="btn btn-outline-primary" href="/schedules"><?= icon('calendar3') ?>Schedules</a>
      </div>
    </div>
  </div>
</section>
