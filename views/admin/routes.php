<?php /** @var array $routes @var array $ports */
$portOptions = function (?int $selected, bool $allowNone) use ($ports): string {
    $html = $allowNone ? '<option value="">None</option>' : '';
    foreach ($ports as $p) $html .= '<option value="' . (int) $p['id'] . '"' . ((int) $p['id'] === $selected ? ' selected' : '') . '>' . e($p['name']) . '</option>';
    return $html;
};
$routeForm = function (?array $r) use ($portOptions): string {
    ob_start(); ?>
    <form class="modal-content" method="post" action="/admin/routes">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($r['id'] ?? 0) ?>">
      <div class="modal-header"><h2 class="modal-title h5"><?= icon($r ? 'pencil-square' : 'plus-circle', 'text-primary') ?> <?= $r ? e("{$r['origin']} → {$r['destination']}") : 'Add route' ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body row g-3">
        <div class="col-6"><label class="form-label"><?= icon('geo-alt') ?> From</label><select class="form-select" name="origin_port_id"><?= $portOptions($r ? (int) $r['origin_port_id'] : null, false) ?></select></div>
        <div class="col-6"><label class="form-label"><?= icon('pin-map') ?> To</label><select class="form-select" name="destination_port_id"><?= $portOptions($r ? (int) $r['destination_port_id'] : null, false) ?></select></div>
        <div class="col-12"><label class="form-label"><?= icon('signpost') ?> Via (optional)</label><select class="form-select" name="via_port_id"><?= $portOptions($r && $r['via_port_id'] ? (int) $r['via_port_id'] : null, true) ?></select></div>
        <div class="col-6"><label class="form-label"><?= icon('clock') ?> Minutes</label><input class="form-control" type="number" min="10" max="1440" name="duration_minutes" required value="<?= (int) ($r['duration_minutes'] ?? 60) ?>"></div>
        <div class="col-6"><label class="form-label"><?= icon('cash') ?> Fare (₱)</label><input class="form-control" type="number" min="0" step="0.01" name="fare" required value="<?= number_format(((int) ($r['base_fare_centavos'] ?? 10000)) / 100, 2, '.', '') ?>"></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="ra<?= (int) ($r['id'] ?? 0) ?>"<?= ($r['is_active'] ?? true) ? ' checked' : '' ?>><label class="form-check-label" for="ra<?= (int) ($r['id'] ?? 0) ?>">Active</label></div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary" type="submit"><?= icon('check2-circle') ?>Save</button></div>
    </form>
    <?php return ob_get_clean();
};
?>
<div class="row g-4">
  <div class="col-xl-8">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('signpost-split') ?>Routes</h2><button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#route-new"><?= icon('plus-lg') ?>Add</button></div>
      <div class="a-table-wrap">
        <table class="a-table">
          <thead><tr><th>Route</th><th>Time</th><th>Fare</th><th>Schedules</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($routes as $r): ?>
              <tr>
                <td data-label="Route"><strong><?= e($r['origin']) ?> → <?= e($r['destination']) ?></strong><?php if ($r['via']): ?><small class="d-block text-muted"><?= icon('signpost') ?> via <?= e($r['via']) ?></small><?php endif ?></td>
                <td data-label="Time"><?= icon('clock') ?> <?= e(duration((int) $r['duration_minutes'])) ?></td>
                <td data-label="Fare"><strong><?= money($r['base_fare_centavos']) ?></strong></td>
                <td data-label="Schedules"><?= (int) $r['schedules'] ?></td>
                <td data-label="Status"><?= $r['is_active'] ? pill('green', 'Active', 'check-circle') : pill('grey', 'Off', 'pause-circle') ?></td>
                <td class="text-end"><button class="btn btn-sm btn-soft" type="button" data-bs-toggle="modal" data-bs-target="#route-<?= (int) $r['id'] ?>" aria-label="Edit"><?= icon('pencil-square') ?></button></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <div class="col-xl-4">
    <section class="a-panel">
      <div class="a-panel-head"><h2><?= icon('geo-alt') ?>Ports</h2></div>
      <ul class="a-list">
        <?php foreach ($ports as $p): ?>
          <li>
            <span class="a-metric-icon tone-<?= $p['is_active'] ? 'blue' : 'grey' ?>"><?= icon('geo-alt-fill') ?></span>
            <div><strong><?= e($p['name']) ?></strong><small><?= e($p['island']) ?> · <?= (int) $p['routes'] ?> routes</small></div>
            <form method="post" action="/admin/ports" class="ms-auto">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="name" value="<?= e($p['name']) ?>"><input type="hidden" name="island" value="<?= e($p['island']) ?>">
              <?php if (!$p['is_active']): ?><input type="hidden" name="is_active" value="1"><?php endif ?>
              <button class="btn btn-sm <?= $p['is_active'] ? 'btn-light' : 'btn-soft' ?>" type="submit" title="<?= $p['is_active'] ? 'Turn off' : 'Turn on' ?>"><?= icon($p['is_active'] ? 'pause-circle' : 'play-circle') ?></button>
            </form>
          </li>
        <?php endforeach ?>
      </ul>
      <form class="p-3 border-top" method="post" action="/admin/ports">
        <?= csrf_field() ?><input type="hidden" name="is_active" value="1">
        <div class="small fw-bold mb-2"><?= icon('plus-circle') ?> Add port</div>
        <div class="d-flex gap-2"><input class="form-control" name="name" placeholder="Port" required aria-label="Port name"><input class="form-control" name="island" placeholder="Island" required aria-label="Island"><button class="btn btn-primary" type="submit" aria-label="Add port"><?= icon('plus-lg') ?></button></div>
      </form>
    </section>
  </div>
</div>
<?php foreach ($routes as $r): ?><div class="modal fade" id="route-<?= (int) $r['id'] ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><?= $routeForm($r) ?></div></div><?php endforeach ?>
<div class="modal fade" id="route-new" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><?= $routeForm(null) ?></div></div>
