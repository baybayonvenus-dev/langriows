<?php
/** @var array $user @var array $trip @var array $manifest @var ?array $scanTicket @var ?array $scanReview @var array $boats @var array $fares @var array $errors @var array $old @var string $key @var int $collected */
$statusTone = ['scheduled' => ['blue', 'calendar-check'], 'boarding' => ['amber', 'door-open'], 'departed' => ['violet', 'arrow-up-right'], 'arrived' => ['green', 'flag'], 'cancelled' => ['red', 'x-octagon']];
[$tone, $ic] = $statusTone[$trip['status']];
$open = in_array($trip['status'], ['scheduled', 'boarding'], true);
$boarded = count(array_filter($manifest, fn($p) => $p['boarding_status'] === 'boarded'));
$noShow = count(array_filter($manifest, fn($p) => $p['boarding_status'] === 'no_show'));
$walkPax = max(1, min(10, (int) ($old['pax'] ?? $_GET['walkin'] ?? 1)));
$admin = is_admin($user);
?>
<div class="a-detail-head">
  <a class="a-icon-btn" href="/admin/trips?date=<?= e(ph_time($trip['departure_at'], 'Y-m-d')) ?>" aria-label="Back"><?= icon('arrow-left') ?></a>
  <div>
    <div class="d-flex align-items-center gap-2 flex-wrap"><strong class="fs-5"><?= e($trip['origin_name']) ?> → <?= e($trip['destination_name']) ?></strong><?= pill($tone, ucfirst($trip['status']), $ic) ?></div>
    <p class="text-muted mb-0 mt-1"><?= icon('clock') ?> <?= e(ph_time($trip['departure_at'], 'D, M j · g:i A')) ?> - <?= e(ph_time($trip['arrival_at'], 'g:i A')) ?> · <?= icon('life-preserver') ?> <?= e($trip['boat_name']) ?></p>
  </div>
  <div class="ms-auto d-flex gap-2 flex-wrap">
    <?php if ($trip['status'] === 'scheduled'): ?>
      <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="board"><button class="btn btn-warning" type="submit"><?= icon('door-open') ?>Start boarding</button></form>
    <?php endif ?>
    <?php if ($open): ?>
      <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" data-confirm="Locks the manifest. Passengers not checked in become no-shows." data-confirm-title="Mark departed?" data-confirm-ok="Departed">
        <?= csrf_field() ?><input type="hidden" name="action" value="depart"><button class="btn btn-primary" type="submit"><?= icon('arrow-up-right-circle') ?>Departed</button></form>
    <?php elseif ($trip['status'] === 'departed'): ?>
      <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="arrive"><button class="btn btn-success" type="submit"><?= icon('flag') ?>Arrived</button></form>
    <?php endif ?>
    <button class="btn btn-light" type="button" data-print><?= icon('printer') ?>Manifest</button>
  </div>
</div>

<div class="a-metrics a-metrics-4">
  <div class="a-metric"><span class="a-metric-icon tone-blue"><?= icon('people-fill') ?></span><div><strong><?= count($manifest) ?>/<?= (int) $trip['capacity'] ?></strong><span>Confirmed</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-green"><?= icon('check2-circle') ?></span><div><strong><?= $boarded ?></strong><span>Boarded</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-amber"><?= icon('people') ?></span><div><strong><?= max(0, count($manifest) - $boarded - $noShow) ?></strong><span>Not checked in</span></div></div>
  <div class="a-metric"><span class="a-metric-icon tone-violet"><?= icon('door-open') ?></span><div><strong><?= max(0, (int) $trip['seats_left']) ?></strong><span>Seats left</span></div></div>
</div>

<div class="row g-4">
  <div class="col-xl-4 order-xl-2">
    <?php if ($open): ?>
      <section class="a-panel">
        <div class="a-panel-head"><h2><?= icon('qr-code-scan') ?>Check-in</h2><span class="small text-muted"><?= max(0, count($manifest) - $boarded - $noShow) ?> waiting</span></div>
        <div class="p-3 d-grid gap-2">
          <button class="btn btn-primary btn-lg checkin-btn" type="button" data-bs-toggle="modal" data-bs-target="#scan-modal" data-scan-autostart><?= icon('qr-code-scan') ?><span><strong>Scan ticket</strong><small>Camera, photo or reference</small></span></button>
          <button class="btn btn-soft btn-lg checkin-btn" type="button" data-bs-toggle="modal" data-bs-target="#walkin-modal"><?= icon('shop') ?><span><strong>Walk-in reservation</strong><small>No booking yet? Reserve here</small></span></button>
          <ol class="scan-steps mt-1"><li class="active">1 · Scan</li><li>2 · Confirm cash</li><li>3 · Check in</li></ol>
        </div>
      </section>
    <?php else: ?>
      <?php $flow = ['scheduled' => ['calendar-check', 'Scheduled'], 'boarding' => ['door-open', 'Boarding'], 'departed' => ['arrow-up-right', 'Departed'], 'arrived' => ['flag', 'Arrived']];
        $at = array_search($trip['status'], array_keys($flow), true); ?>
      <section class="a-panel">
        <div class="a-panel-head"><h2><?= icon('clipboard-data') ?>Trip summary</h2><?= pill($tone, ucfirst($trip['status']), $ic) ?></div>
        <div class="p-3">
          <?php if ($at === false): ?>
            <div class="status-banner tone-red mb-3"><?= icon('x-octagon') ?><div><strong>Trip cancelled</strong><span><?= e($trip['cancel_reason'] ?? 'Cancelled by the operator.') ?></span></div></div>
          <?php else: ?>
            <ol class="timeline mb-3">
              <?php $i = 0; foreach ($flow as [$fic, $label]): ?>
                <li class="<?= $i++ <= $at ? 'done' : '' ?>"><span><?= icon($fic) ?></span><?= e($label) ?></li>
              <?php endforeach ?>
            </ol>
          <?php endif ?>
          <div class="summary-row"><span><?= icon('cash-stack') ?> Collected</span><strong><?= money($collected) ?></strong></div>
          <div class="summary-row"><span><?= icon('check2-circle') ?> Boarded</span><strong><?= $boarded ?> of <?= count($manifest) ?></strong></div>
          <div class="summary-row"><span><?= icon('person-x') ?> No-shows</span><strong><?= $noShow ?></strong></div>
          <div class="summary-row border-0"><span><?= icon('people') ?> Seats used</span><strong><?= (int) $trip['capacity'] ? (int) round($boarded / (int) $trip['capacity'] * 100) : 0 ?>%</strong></div>
          <button class="btn btn-soft w-100 mt-3" type="button" data-print><?= icon('printer') ?>Print manifest</button>
          <p class="small text-muted mt-2 mb-0"><?= icon('lock') ?> Check-in and walk-in reservations close when a trip departs.</p>
        </div>
      </section>
    <?php endif ?>

    <?php if ($admin && $open): ?>
      <section class="a-panel mt-4">
        <div class="a-panel-head"><h2><?= icon('sliders') ?>Change trip</h2></div>
        <div class="p-3 d-grid gap-3">
          <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" class="d-flex gap-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="boat">
            <select class="form-select" name="boat_id" aria-label="Boat"><?php foreach ($boats as $b): ?><option value="<?= (int) $b['id'] ?>"<?= (int) $b['id'] === (int) $trip['boat_id'] ? ' selected' : '' ?>><?= e($b['name']) ?> (<?= (int) $b['passenger_capacity'] ?>)</option><?php endforeach ?></select>
            <button class="btn btn-soft" type="submit" title="Swap boat"><?= icon('arrow-left-right') ?></button>
          </form>
          <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" class="d-flex gap-2" data-confirm="All booked passengers get a delay notice." data-confirm-title="Delay trip?" data-confirm-ok="Delay">
            <?= csrf_field() ?><input type="hidden" name="action" value="delay">
            <input class="form-control" type="datetime-local" name="departure" value="<?= e(ph_time($trip['departure_at'], 'Y-m-d\TH:i')) ?>" aria-label="New departure">
            <button class="btn btn-soft" type="submit" title="Delay"><?= icon('clock-history') ?></button>
          </form>
          <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" data-confirm="Every booking is cancelled with a full refund and a notice." data-confirm-title="Cancel this trip?" data-confirm-ok="Cancel trip">
            <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
            <input class="form-control mb-2" name="reason" required maxlength="200" placeholder="Reason, e.g. Signal No. 2" aria-label="Reason">
            <button class="btn btn-outline-danger w-100" type="submit"><?= icon('x-octagon') ?>Cancel trip</button>
          </form>
        </div>
      </section>
    <?php endif ?>
  </div>

  <div class="col-xl-8 order-xl-1">
    <section class="a-panel print-area">
      <div class="a-panel-head"><h2><?= icon('clipboard-check') ?>Passenger manifest</h2>
        <span class="small text-muted"><?= $boarded ?> boarded<?= $noShow ? " · {$noShow} no-show" : '' ?></span></div>
      <div class="print-only p-3">
        <strong>SakayCaluya passenger manifest</strong> · <?= e($trip['origin_name']) ?> → <?= e($trip['destination_name']) ?> ·
        <?= e(ph_time($trip['departure_at'], 'M j, Y g:i A')) ?> · <?= e($trip['boat_name']) ?> · capacity <?= (int) $trip['capacity'] ?>
      </div>
      <?php if (!$manifest): ?><div class="a-empty"><?= icon('people') ?>No confirmed passengers yet.</div><?php endif ?>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>#</th><th>Name</th><th>Age/Sex</th><th>Fare</th><th>Ref</th><th>Emergency</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($manifest as $n => $p):
                $st = ['boarded' => ['violet', 'Boarded', 'check2'], 'no_show' => ['grey', 'No-show', 'person-x'], 'not_boarded' => ['blue', 'Waiting', 'hourglass']][$p['boarding_status']]; ?>
              <tr>
                <td data-label="#"><?= $n + 1 ?></td>
                <td data-label="Name"><strong><?= e($p['full_name']) ?></strong><small class="d-block text-muted"><?= e($p['nationality']) ?></small></td>
                <td data-label="Age/Sex"><?= (new DateTimeImmutable($p['birthdate']))->diff(new DateTimeImmutable())->y ?>/<?= e($p['sex']) ?></td>
                <td data-label="Fare"><?= e($p['fare_label']) ?><?= $p['id_number'] ? '<small class="d-block text-muted">' . icon('person-vcard') . ' ' . e($p['id_number']) . '</small>' : '' ?></td>
                <td data-label="Ref"><a href="/admin/bookings/<?= e($p['reference']) ?>"><?= e($p['reference']) ?></a> <?= icon($p['channel'] === 'counter' ? 'shop' : 'globe2', 'text-muted') ?></td>
                <td data-label="Emergency"><small><?= e($p['emergency_name'] ?: '-') ?><?= $p['emergency_mobile'] ? '<br>' . e($p['emergency_mobile']) : '' ?></small></td>
                <td data-label="Status"><?= pill($st[0], $st[1], $st[2]) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<?php if ($open): ?>
<div class="modal fade" id="scan-modal" tabindex="-1" aria-labelledby="scan-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="scan-title"><?= icon('qr-code-scan', 'text-primary') ?> Scan ticket</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" data-scan-form data-jsqr="<?= e(asset('vendor/jsQR.js')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="scan">
          <div class="scan-actions">
            <button class="btn btn-primary" type="button" data-scan-start><?= icon('camera') ?>Scan QR</button>
            <label class="btn btn-soft scan-upload" for="scan-file"><?= icon('image') ?>Upload photo</label>
            <input class="visually-hidden" type="file" id="scan-file" accept="image/*" data-scan-file>
          </div>
          <div class="scan-box" data-scan-box hidden>
            <video data-scan-video playsinline muted></video>
            <span class="scan-frame" aria-hidden="true"></span>
            <button class="btn btn-light btn-sm scan-stop" type="button" data-scan-stop><?= icon('x-lg') ?>Stop</button>
          </div>
          <p class="scan-status" data-scan-status role="status" aria-live="polite"><?= icon('info-circle') ?><span>Scan the passenger's QR ticket, or upload a photo or screenshot of it.</span></p>
          <div class="scan-or"><span>or type the reference</span></div>
          <div class="d-flex gap-2">
            <div class="input-icon flex-fill"><?= icon('upc-scan') ?><input class="form-control text-uppercase" id="scan-ref" name="reference" placeholder="SC-XXXXXX" autocomplete="off" required maxlength="40" aria-label="Booking reference"></div>
            <button class="btn btn-dark-navy" type="submit"><?= icon('search') ?>Review</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php if ($scanTicket && $scanReview): ?>
<div class="modal fade" id="review-modal" tabindex="-1" aria-labelledby="review-title" aria-hidden="true" data-open>
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="review-title"><?= icon('ticket-perforated', 'text-primary') ?> Ticket scanned</h2>
        <span class="ms-auto"><?= pill('green', 'Reserved', 'check-circle') ?></span>
        <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div>
          <strong class="ref ref-lg"><?= e($scanTicket['reference']) ?></strong>
          <ul class="list-unstyled my-3">
            <?php foreach ($scanTicket['passengers'] as $p): ?>
              <li class="mb-2"><strong><?= e($p['full_name']) ?></strong><small class="d-block text-muted"><?= e($p['fare_label']) ?><?= $p['id_number'] ? ' · ID: ' . e($p['id_number']) : '' ?></small></li>
            <?php endforeach ?>
          </ul>
          <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3"><span>Cash to collect</span><strong class="fs-4"><?= money($scanTicket['due']) ?></strong></div>
          <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="collect">
            <input type="hidden" name="reference" value="<?= e($scanTicket['reference']) ?>">
            <input type="hidden" name="scan_token" value="<?= e($scanReview['token']) ?>">
            <?php if ($scanTicket['due'] > 0): ?>
              <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="cash-received" name="cash_received" value="1" required><label class="form-check-label" for="cash-received">I received <?= money($scanTicket['due']) ?> in cash and checked discount IDs.</label></div>
            <?php else: ?><p class="small text-success">Fare already received. Check passenger details before check-in.</p><?php endif ?>
            <button class="btn btn-success w-100" type="submit"><?= icon('check2-circle') ?><?= $scanTicket['due'] > 0 ? 'Confirm cash & check in' : 'Check in · fare received' ?></button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif ?>
<?php endif ?>

<?php if ($open): ?>
<div class="modal fade" id="walkin-modal" tabindex="-1" aria-labelledby="walkin-title" aria-hidden="true"<?= isset($_GET['walkin']) || $errors ? ' data-open' : '' ?>>
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h2 class="modal-title h5" id="walkin-title"><?= icon('shop', 'text-primary') ?> Walk-in reservation</h2>
          <small class="text-muted"><?= e($trip['origin_name']) ?> → <?= e($trip['destination_name']) ?> · <?= e(ph_time($trip['departure_at'], 'g:i A')) ?> · <?= max(0, (int) $trip['seats_left']) ?> seats left</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form class="walkin-count" method="get" data-autosubmit>
          <label class="form-label mb-0" for="walkin"><?= icon('people') ?> Passengers</label>
          <select class="form-select walkin-select" id="walkin" name="walkin"><?php for ($i = 1; $i <= min(10, max(1, (int) $trip['seats_left'])); $i++): ?><option<?= $i === $walkPax ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select>
        </form>
        <form method="post" action="/admin/trips/<?= (int) $trip['id'] ?>" id="bookForm" data-fare="<?= (int) $trip['fare_centavos'] ?>" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="walkin"><input type="hidden" name="key" value="<?= e($key) ?>"><input type="hidden" name="pax" value="<?= $walkPax ?>">
          <?php if (isset($errors['form'])): ?><div class="alert alert-danger small"><?= icon('exclamation-octagon') ?> <?= e($errors['form']) ?></div><?php endif ?>
          <?php for ($i = 0; $i < $walkPax; $i++): $o = $old['p'][$i] ?? []; ?>
            <div class="walkin-pax">
              <div class="small fw-bold mb-2"><?= icon('person') ?> Passenger <?= $i + 1 ?></div>
              <input class="form-control mb-2<?= invalid($errors, "p{$i}.full_name") ?>" name="p[<?= $i ?>][full_name]" placeholder="Full name" value="<?= e($o['full_name'] ?? '') ?>" aria-label="Full name">
              <?= field_error($errors, "p{$i}.full_name") ?>
              <div class="d-flex gap-2 mb-2">
                <select class="form-select<?= invalid($errors, "p{$i}.sex") ?>" name="p[<?= $i ?>][sex]" aria-label="Sex"><option value="">Sex</option><option value="M"<?= ($o['sex'] ?? '') === 'M' ? ' selected' : '' ?>>M</option><option value="F"<?= ($o['sex'] ?? '') === 'F' ? ' selected' : '' ?>>F</option></select>
                <input class="form-control<?= invalid($errors, "p{$i}.birthdate") ?>" type="date" name="p[<?= $i ?>][birthdate]" value="<?= e($o['birthdate'] ?? '') ?>" aria-label="Birthdate">
              </div>
              <div class="d-flex gap-2">
                <select class="form-select<?= invalid($errors, "p{$i}.fare_type") ?>" name="p[<?= $i ?>][fare_type]" data-fare-select aria-label="Fare type">
                  <?php foreach ($fares as $f): ?><option value="<?= e($f['code']) ?>" data-discount="<?= e($f['discount_percent']) ?>" data-id="<?= $f['requires_id'] ? '1' : '0' ?>"<?= ($o['fare_type'] ?? 'regular') === $f['code'] ? ' selected' : '' ?>><?= e($f['label']) ?></option><?php endforeach ?>
                </select>
                <input class="form-control<?= invalid($errors, "p{$i}.id_number") ?>" name="p[<?= $i ?>][id_number]" placeholder="ID no." value="<?= e($o['id_number'] ?? '') ?>" aria-label="ID number" data-id-input>
              </div>
              <?php foreach (['sex', 'birthdate', 'fare_type', 'id_number'] as $k) echo field_error($errors, "p{$i}.{$k}"); ?>
            </div>
          <?php endfor ?>
          <input class="form-control mt-3" name="mobile" type="tel" placeholder="Mobile number (optional)" value="<?= e($old['mobile'] ?? '') ?>" aria-label="Mobile">
        </form>
      </div>
      <div class="modal-footer justify-content-between">
        <small class="text-muted"><?= icon('qr-code') ?> Give the QR ticket, then scan it to collect cash.</small>
        <button class="btn btn-primary" type="submit" form="bookForm"><?= icon('ticket-perforated') ?>Reserve · <span data-total><?= money((int) $trip['fare_centavos'] * $walkPax) ?></span></button>
      </div>
    </div>
  </div>
</div>
<?php endif ?>
