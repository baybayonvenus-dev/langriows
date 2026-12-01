<?php /** @var array $schedules @var array $routes @var array $boats */
$dayNames = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']; ?>
<div class="a-toolbar">
  <div class="a-chips"><span class="chip"><?= icon('clock') ?><?= count($schedules) ?> schedules</span><span class="chip"><?= icon('check-circle') ?><?= count(array_filter($schedules, fn($s) => $s['is_active'])) ?> active</span></div>
  <form class="ms-auto" method="post" action="/admin/schedules/generate"><?= csrf_field() ?><button class="btn btn-soft" type="submit"><?= icon('arrow-repeat') ?>Create next 30 days</button></form>
  <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#sched-new"><?= icon('plus-lg') ?>Add schedule</button>
</div>

<section class="a-panel">
  <div class="a-table-wrap">
    <table class="a-table">
      <thead><tr><th>Departs</th><th>Route</th><th>Boat</th><th>Days</th><th>Upcoming</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($schedules as $s): $days = array_map('intval', explode(',', trim($s['days_of_week'], '{}'))); ?>
          <tr>
            <td data-label="Departs"><strong><?= e(date('g:i A', strtotime($s['departure_time']))) ?></strong><small class="d-block text-muted"><?= e(duration((int) $s['duration_minutes'])) ?></small></td>
            <td data-label="Route"><?= e($s['origin']) ?> → <?= e($s['destination']) ?></td>
            <td data-label="Boat"><?= icon('life-preserver') ?> <?= e($s['boat_name']) ?></td>
            <td data-label="Days"><div class="day-dots"><?php foreach ($dayNames as $i => $d): ?><span class="<?= in_array($i, $days, true) ? 'on' : '' ?>"><?= $d ?></span><?php endforeach ?></div></td>
            <td data-label="Upcoming"><?= (int) $s['upcoming'] ?> trips</td>
            <td data-label="Status"><?= $s['is_active'] ? pill('green', 'Active', 'play-circle') : pill('grey', 'Paused', 'pause-circle') ?></td>
            <td class="text-end"><form method="post" action="/admin/schedules"><?= csrf_field() ?><input type="hidden" name="toggle" value="<?= (int) $s['id'] ?>"><button class="btn btn-sm btn-light" type="submit" title="<?= $s['is_active'] ? 'Pause' : 'Resume' ?>"><?= icon($s['is_active'] ? 'pause-fill' : 'play-fill') ?></button></form></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</section>

<div class="modal fade" id="sched-new" tabindex="-1" aria-labelledby="schedTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="/admin/schedules">
      <?= csrf_field() ?>
      <div class="modal-header"><h2 class="modal-title h5" id="schedTitle"><?= icon('plus-circle', 'text-primary') ?> Add schedule</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="s-route"><?= icon('signpost-split') ?> Route</label><select class="form-select" id="s-route" name="route_id"><?php foreach ($routes as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach ?></select></div>
        <div class="col-7"><label class="form-label" for="s-boat"><?= icon('life-preserver') ?> Boat</label><select class="form-select" id="s-boat" name="boat_id"><?php foreach ($boats as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach ?></select></div>
        <div class="col-5"><label class="form-label" for="s-time"><?= icon('clock') ?> Time</label><input class="form-control" type="time" id="s-time" name="departure_time" required></div>
        <div class="col-12"><span class="form-label d-block"><?= icon('calendar-week') ?> Days</span><div class="amenity-picks">
          <?php foreach ($dayNames as $i => $d): ?><label class="amenity-pick"><input type="checkbox" name="days[]" value="<?= $i ?>" checked><span><?= $d ?></span></label><?php endforeach ?></div></div>
        <div class="col-6"><label class="form-label" for="s-from">From</label><input class="form-control" type="date" id="s-from" name="valid_from" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-6"><label class="form-label" for="s-to">Until (optional)</label><input class="form-control" type="date" id="s-to" name="valid_to"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary" type="submit"><?= icon('check2-circle') ?>Save &amp; create trips</button></div>
    </form>
  </div>
</div>
