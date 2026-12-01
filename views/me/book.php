<?php /** schedule_data() vars + $base */ ?>
<div class="page-head">
  <span class="icon-tile icon-tile-lg"><?= icon('calendar-plus') ?></span>
  <div><h1>Book a Trip</h1><p>Choose your route and date.</p></div>
  <div class="actions"><?= booking_steps(1) ?></div>
</div>
<?php require ROOT . '/views/partials/trip-search.php'; ?>
