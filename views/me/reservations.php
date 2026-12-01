<?php
/** @var array $user @var array $list @var string $tab @var string $search @var array $counts @var int $total */
$tabUrl = fn(string $t) => '/me/reservations?tab=' . $t;
$tabIcons = ['upcoming' => 'calendar-check', 'past' => 'clock-history', 'cancelled' => 'x-circle'];
$empty = [
    'upcoming'  => ['calendar-plus', 'No upcoming trips', 'Book your next boat trip in a few taps.'],
    'past'      => ['clock-history', 'No past trips yet', 'Finished trips show here.'],
    'cancelled' => ['emoji-smile', 'No cancelled bookings', 'Nothing was cancelled.'],
][$tab];
?>
<div class="page-head">
  <span class="icon-tile icon-tile-lg"><?= icon('ticket-perforated') ?></span>
  <div><h1>My Bookings</h1><p><?= $total ?> booking<?= $total === 1 ? '' : 's' ?> · reservations and QR tickets</p></div>
  <a class="btn btn-primary actions" href="/me/book"><?= icon('plus-lg') ?>Book a trip</a>
</div>

<div class="toolbar">
  <nav class="chips" aria-label="Filter bookings">
    <?php foreach (RESERVATION_TABS as $key => $label): ?>
      <a class="chip<?= $key === $tab ? ' active' : '' ?>" href="<?= $tabUrl($key) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>>
        <?= icon($tabIcons[$key]) ?><?= e($label) ?><span class="count"><?= $counts[$key] ?></span>
      </a>
    <?php endforeach ?>
  </nav>
  <form class="search-box" method="get" action="/me/reservations" role="search">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?= icon('search') ?>
    <input class="form-control" type="search" name="q" value="<?= e($search) ?>" placeholder="Reference or port" aria-label="Search bookings">
  </form>
</div>

<?php if (!$list): ?>
  <div class="card-sc empty">
    <?php if ($search !== ''): ?>
      <span class="icon-tile icon-tile-lg tone-grey"><?= icon('search') ?></span>
      <h2>No match for "<?= e($search) ?>"</h2>
      <a class="btn btn-outline-primary" href="<?= $tabUrl($tab) ?>"><?= icon('x-lg') ?>Clear search</a>
    <?php else: ?>
      <span class="icon-tile icon-tile-lg"><?= icon($empty[0]) ?></span>
      <h2><?= e($empty[1]) ?></h2>
      <p><?= e($empty[2]) ?></p>
      <a class="btn btn-primary" href="/me/book"><?= icon('calendar-plus') ?>Find a trip</a>
    <?php endif ?>
  </div>
<?php endif ?>

<div class="booking-grid">
<?php foreach ($list as $b): $v = $b['view']; $ref = $b['reference']; ?>
  <article class="card-sc booking<?= in_array($v['tab'], ['past', 'cancelled'], true) ? ' is-muted' : '' ?>">
    <a class="booking-main" href="/me/reservations/<?= e($ref) ?>">
      <?= photo($b['boat_photo'], $b['boat_name'], 320, 220, 'booking-photo') ?>
      <div class="min-w-0">
        <div class="d-flex align-items-center gap-2 flex-wrap mb-1"><?= pill($v['tone'], $v['label'], $v['icon']) ?><span class="ref"><?= e($ref) ?></span></div>
        <h2 class="booking-route"><?= e($b['origin']) ?> <?= icon('arrow-right') ?> <?= e($b['destination']) ?></h2>
        <div class="meta">
          <span><?= icon('calendar-event') ?><?= e(ph_time($b['departure_at'], 'D, M j')) ?></span>
          <span><?= icon('clock') ?><?= e(ph_time($b['departure_at'], 'g:i A')) ?></span>
          <span><?= icon('people') ?><?= (int) $b['pax_count'] ?></span>
        </div>
      </div>
      <div class="booking-side">
        <span class="amount"><?= money($b['total_centavos']) ?></span>
        <?= icon('chevron-right', 'text-muted') ?>
      </div>
    </a>

    <?php if ($v['show_ticket']): ?>
      <div class="note-bar"><?= icon('qr-code-scan') ?>
        <?= (int) $b['net_paid'] >= (int) $b['total_centavos'] ? 'Fare received' : 'Reserved · pay cash to the collector after your QR is scanned.' ?>
      </div>
    <?php elseif ($b['status'] === 'cancelled'): ?>
      <div class="note-bar"><?= icon('arrow-counterclockwise') ?>
        <?= (int) $b['refunded'] > 0 ? 'Refund ' . money($b['refunded']) . ' · ' . ((int) $b['refunds_open'] > 0 ? 'processing' : 'sent') : 'No refund due' ?>
      </div>
    <?php endif ?>

    <div class="booking-actions">
      <a class="btn btn-sm btn-soft" href="/me/reservations/<?= e($ref) ?>"><?= icon($v['show_ticket'] ? 'qr-code' : 'eye') ?><?= $v['show_ticket'] ? 'Ticket' : 'Details' ?></a>
      <button class="btn btn-sm btn-light" type="button" data-copy="<?= e($ref) ?>" aria-label="Copy reference <?= e($ref) ?>"><?= icon('copy') ?></button>
      <?php if ($v['cancellable']): ?>
        <span class="ms-auto cancel-chip" data-hold><span class="hold-live"><?= icon('hourglass-split') ?> <span class="timer" data-countdown="<?= e(date(DATE_ATOM, $v['cancel_until'])) ?>">--:--</span></span></span>
        <form method="post" action="/me/reservations/cancel"
              data-confirm="<?= e($v['refund_text']) ?>" data-confirm-title="Cancel <?= e($ref) ?>?" data-confirm-ok="Cancel booking">
          <?= csrf_field() ?>
          <input type="hidden" name="reference" value="<?= e($ref) ?>">
          <input type="hidden" name="back" value="<?= e($tabUrl($tab)) ?>">
          <button class="btn btn-sm btn-outline-danger" type="submit"><?= icon('x-lg') ?>Cancel</button>
        </form>
      <?php endif ?>
    </div>
  </article>
<?php endforeach ?>
</div>
