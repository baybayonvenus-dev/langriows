<?php /** @var array $b @var array $trips */ ?>
<div class="page-head">
  <a class="icon-btn" href="/me/reservations/<?= e($b['reference']) ?>" aria-label="Back to booking"><?= icon('arrow-left') ?></a>
  <div><h1>Move Trip</h1><p><?= icon('arrow-left-right') ?> <?= e($b['origin']) ?> → <?= e($b['destination']) ?> · same fare · one free move</p></div>
</div>

<div class="card-sc card-pad mb-4 d-flex align-items-center gap-3 flex-wrap">
  <span class="icon-tile tone-amber"><?= icon('calendar-x') ?></span>
  <div><div class="small text-muted">Current trip</div><strong><?= e(ph_time($b['departure_at'], 'D, M j · g:i A')) ?></strong></div>
  <span class="ref ms-auto"><?= e($b['reference']) ?></span>
</div>

<?php if (!$trips): ?>
  <div class="card-sc empty"><span class="icon-tile icon-tile-lg"><?= icon('calendar-x') ?></span><h2>No other trips with enough seats</h2><p>Check again later.</p></div>
<?php endif ?>
<div class="d-grid gap-2">
  <?php foreach ($trips as $t): ?>
    <form class="card-sc move-row" method="post" action="/me/reservations/<?= e($b['reference']) ?>/move"
          data-confirm="Move to <?= e(ph_time($t['departure_at'], 'D, M j · g:i A')) ?>? You can only move once." data-confirm-title="Move trip?" data-confirm-ok="Move">
      <?= csrf_field() ?><input type="hidden" name="trip_id" value="<?= (int) $t['id'] ?>">
      <span class="date-block date-block-sm"><small><?= e(ph_time($t['departure_at'], 'M')) ?></small><strong><?= e(ph_time($t['departure_at'], 'j')) ?></strong></span>
      <div class="min-w-0 flex-grow-1">
        <strong><?= e(ph_time($t['departure_at'], 'l · g:i A')) ?></strong>
        <div class="small text-muted"><?= icon('life-preserver') ?> <?= e($t['boat_name']) ?> · <?= icon('person-check') ?> <?= (int) $t['seats_left'] ?> seats</div>
      </div>
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('arrow-left-right') ?>Move</button>
    </form>
  <?php endforeach ?>
</div>
