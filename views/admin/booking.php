<?php /** @var array $user @var array $b @var array $view @var array $passengers @var array $payments @var array $refunds @var array $history */
$v = $view;
$qr = $v['show_ticket'];
$boardTone = ['boarded' => ['violet', 'check2', 'Boarded'], 'no_show' => ['grey', 'person-x', 'No-show'], 'not_boarded' => ['blue', 'hourglass', 'Waiting']];
?>
<div class="a-detail-head">
  <a class="a-icon-btn" href="/admin/bookings" aria-label="Back"><?= icon('arrow-left') ?></a>
  <div>
    <div class="d-flex align-items-center gap-2 flex-wrap"><span class="ref ref-lg"><?= e($b['reference']) ?></span><?= pill($v['tone'], $v['label'], $v['icon']) ?>
      <?= pill('grey', $b['channel'] === 'counter' ? 'Walk-in' : 'Online', $b['channel'] === 'counter' ? 'shop' : 'globe2') ?></div>
    <p class="text-muted mb-0 mt-1"><?= e($b['origin']) ?> → <?= e($b['destination']) ?> · <?= e(ph_time($b['departure_at'], 'D, M j · g:i A')) ?> · <?= e($b['boat_name']) ?></p>
  </div>
  <div class="ms-auto d-flex gap-2 flex-wrap">
    <a class="btn btn-soft" href="/admin/trips/<?= (int) $b['trip_id'] ?>"><?= icon('qr-code-scan') ?>Trip &amp; check-in</a>
    <?php if (in_array($b['status'], ['held', 'confirmed'], true) && !in_array($b['trip_status'], ['departed', 'arrived'], true)): ?>
      <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#cancelModal"><?= icon('x-circle') ?>Cancel</button>
    <?php endif ?>
  </div>
</div>

<div class="a-metrics a-metrics-4">
  <div class="a-metric"><span class="a-metric-icon tone-blue"><?= icon('people') ?></span><div><strong><?= (int) $b['pax_count'] ?></strong><span>Passengers</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-violet"><?= icon('receipt') ?></span><div><strong><?= money($b['total_centavos']) ?></strong><span>Total</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-green"><?= icon('cash-coin') ?></span><div><strong><?= money($b['net_paid']) ?></strong><span>Net paid</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-amber"><?= icon('person-badge') ?></span><div><strong class="text-truncate d-block"><?= e($b['account_name'] ?: 'Walk-in') ?></strong><span><?= e($b['email'] ?? 'No account') ?></span></div></div>
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <?php if ($qr): ?>
    <section class="a-panel p-3 mb-4">
      <div class="ticket-qr-row">
        <div class="ticket-qr" data-qr="<?= e($b['reference']) ?>" role="img" aria-label="Reservation QR for <?= e($b['reference']) ?>"></div>
        <div><strong class="ref ref-lg"><?= e($b['reference']) ?></strong>
          <p class="small text-muted mt-2">Give this ticket to the passenger. The collector scans it, confirms cash received, then checks them in.</p>
          <button class="btn btn-soft btn-sm" type="button" data-print><?= icon('printer') ?>Print ticket</button>
        </div>
      </div>
    </section>
    <?php endif ?>
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('people') ?>Passengers</h2></div>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Name</th><th>Age / Sex</th><th>Fare</th><th>ID</th><th>Boarding</th></tr></thead>
          <tbody>
            <?php foreach ($passengers as $p): [$tone, $ic, $label] = $boardTone[$p['boarding_status']]; ?>
              <tr>
                <td data-label="Name"><strong><?= e($p['full_name']) ?></strong><?php if ($p['mobile']): ?><small class="d-block text-muted"><?= icon('phone') ?> <?= e($p['mobile']) ?></small><?php endif ?></td>
                <td data-label="Age / Sex"><?= (new DateTimeImmutable($p['birthdate']))->diff(new DateTimeImmutable())->y ?> · <?= e($p['sex']) ?></td>
                <td data-label="Fare"><?= e($p['fare_label']) ?> · <?= money($p['fare_centavos']) ?></td>
                <td data-label="ID"><?= e($p['id_number'] ?: '-') ?></td>
                <td data-label="Boarding"><?= pill($tone, $label, $ic) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="a-panel mt-4">
      <div class="a-panel-head"><h2><?= icon('wallet2') ?>Payments &amp; refunds</h2></div>
      <?php if (!$payments): ?><div class="a-empty"><?= icon('hourglass') ?>Fare not collected. Scan the QR on the trip page before receiving cash.</div><?php endif ?>
      <ul class="a-list">
        <?php foreach ($payments as $p): ?>
          <li><span class="a-metric-icon tone-<?= $p['status'] === 'paid' ? 'green' : ($p['status'] === 'failed' ? 'red' : 'amber') ?>"><?= icon($p['provider'] === 'cash' ? 'cash' : 'credit-card') ?></span>
            <div><strong><?= money($p['amount_centavos']) ?> · <?= e(ucfirst($p['provider'])) ?></strong><small><?= e(ucfirst($p['status'])) ?><?= $p['paid_at'] ? ' · ' . e(ph_time($p['paid_at'])) : '' ?><?= $p['provider_ref'] ? ' · ' . e($p['provider_ref']) : '' ?></small></div></li>
        <?php endforeach ?>
        <?php foreach ($refunds as $r): ?>
          <li><span class="a-metric-icon tone-violet"><?= icon('arrow-counterclockwise') ?></span>
            <div><strong>Refund <?= money($r['amount_centavos']) ?></strong><small><?= e(ucfirst($r['status'])) ?> · <?= e($r['reason']) ?></small></div>
            <?php if ($r['status'] === 'pending' && is_admin($user)): ?>
              <form class="ms-auto" method="post" action="/admin/refunds/process" data-confirm="Send <?= e(money($r['amount_centavos'])) ?> back to the passenger?" data-confirm-title="Send refund?" data-confirm-ok="Send">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="reference" value="<?= e($b['reference']) ?>">
                <button class="btn btn-sm btn-primary" type="submit"><?= icon('send') ?>Send</button>
              </form>
            <?php endif ?></li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>
  <div class="col-xl-4">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('clock-history') ?>History</h2></div>
      <ol class="a-timeline">
        <?php foreach ($history as $h): ?>
          <li><strong><?= e($h['action'] === 'INSERT' ? 'Created' : ($h['before_status'] !== $h['after_status'] ? ucfirst((string) $h['after_status']) : 'Updated')) ?></strong>
            <small><?= e(ph_time($h['created_at'])) ?> · <?= e($h['actor'] ?: 'System') ?></small></li>
        <?php endforeach ?>
      </ol>
    </section>
  </div>
</div>

<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="/admin/bookings/cancel">
      <?= csrf_field() ?><input type="hidden" name="reference" value="<?= e($b['reference']) ?>">
      <div class="modal-header"><h2 class="modal-title h5" id="cancelTitle"><?= icon('x-circle', 'text-danger') ?> Cancel <?= e($b['reference']) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <p class="small text-muted"><?= icon('info-circle') ?> Policy: <?= e($v['refund_text']) ?></p>
        <label class="form-label" for="reason">Reason</label>
        <input class="form-control mb-3" id="reason" name="reason" maxlength="200" placeholder="e.g. Passenger request at counter">
        <div class="form-check"><input class="form-check-input" type="checkbox" id="full_refund" name="full_refund" value="1"><label class="form-check-label" for="full_refund">Full refund (operator fault)</label></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep</button><button class="btn btn-danger" type="submit"><?= icon('x-circle') ?>Cancel booking</button></div>
    </form>
  </div>
</div>
