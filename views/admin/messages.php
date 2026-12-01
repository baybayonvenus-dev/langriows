<?php /** @var array $rows @var string $status @var array $counts */
$chips = ['new' => ['New', 'envelope'], 'read' => ['Read', 'envelope-open'], 'closed' => ['Closed', 'archive']]; ?>
<div class="a-toolbar">
  <div class="a-chips">
    <?php foreach ($chips as $k => [$label, $ic]): ?>
      <a class="chip<?= $status === $k ? ' active' : '' ?>" href="/admin/messages?status=<?= $k ?>"><?= icon($ic) ?><?= $label ?><span class="count"><?= (int) ($counts[$k] ?? 0) ?></span></a>
    <?php endforeach ?>
  </div>
</div>
<?php if (!$rows): ?><section class="a-panel"><div class="a-empty"><?= icon('inbox') ?>Inbox empty.</div></section><?php endif ?>
<div class="a-msg-list">
  <?php foreach ($rows as $m): ?>
    <article class="a-panel a-msg">
      <div class="a-msg-head">
        <span class="avatar avatar-xs"><?= e(initials($m['name'])) ?></span>
        <div class="min-w-0"><strong><?= e($m['name']) ?></strong><small class="d-block text-muted"><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a> · <?= e(time_ago($m['created_at'])) ?></small></div>
        <span class="ms-auto d-flex gap-1 flex-wrap"><?= pill('blue', $m['subject'], 'tag') ?><?php if ($m['booking_ref']): ?><a href="/admin/bookings/<?= e($m['booking_ref']) ?>"><?= pill('violet', $m['booking_ref'], 'ticket-perforated') ?></a><?php endif ?></span>
      </div>
      <p class="a-msg-body"><?= nl2br(e($m['message'])) ?></p>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-sm btn-primary" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . $m['subject']) ?>"><?= icon('reply') ?>Reply</a>
        <?php foreach ($chips as $k => [$label, $ic]): if ($k === $m['status']) continue; ?>
          <form method="post" action="/admin/messages"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="status" value="<?= $k ?>"><button class="btn btn-sm btn-light" type="submit"><?= icon($ic) ?><?= $label ?></button></form>
        <?php endforeach ?>
      </div>
    </article>
  <?php endforeach ?>
</div>
