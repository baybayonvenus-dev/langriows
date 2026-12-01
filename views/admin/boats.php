<?php /** @var array $boats @var array $photos */
$statusTone = ['active' => ['green', 'check-circle'], 'maintenance' => ['amber', 'tools'], 'retired' => ['grey', 'archive']];
$seats = array_sum(array_map(fn($b) => $b['status'] === 'active' ? (int) $b['passenger_capacity'] : 0, $boats));
$boatForm = function (?array $b) use ($photos): string {
    $amen = $b ? explode(',', trim($b['amenities'], '{}')) : ['life_vests'];
    ob_start(); ?>
    <form class="modal-content" method="post" action="/admin/boats" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($b['id'] ?? 0) ?>">
      <div class="modal-header"><h2 class="modal-title h5"><?= icon($b ? 'pencil-square' : 'plus-circle', 'text-primary') ?> <?= $b ? e($b['name']) : 'Add boat' ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body row g-3">
        <div class="col-md-7"><label class="form-label">Name</label><input class="form-control" name="name" required value="<?= e($b['name'] ?? '') ?>" placeholder="MV Caluya Express"></div>
        <div class="col-md-5"><label class="form-label">Type</label><select class="form-select" name="type"><?php foreach (BOAT_TYPES as $k => $l): ?><option value="<?= $k ?>"<?= ($b['type'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></div>
        <div class="col-md-5"><label class="form-label">MARINA reg. no.</label><input class="form-control text-uppercase" name="marina_reg_no" required value="<?= e($b['marina_reg_no'] ?? '') ?>"></div>
        <div class="col-md-3"><label class="form-label">Seats</label><input class="form-control" type="number" min="1" max="2000" name="passenger_capacity" required value="<?= (int) ($b['passenger_capacity'] ?? 40) ?>"></div>
        <div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><?php foreach (['active', 'maintenance', 'retired'] as $s): ?><option<?= ($b['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach ?></select></div>
        <?php $cur = (string) ($b['photo_path'] ?? ''); $fid = 'boat-photo-' . (int) ($b['id'] ?? 0); ?>
        <div class="col-12">
          <span class="form-label d-block">Photo</span>
          <div class="photo-pick">
            <div class="photo-pick-preview">
              <span class="photo-pick-empty"><?= icon('image') ?><small>No photo yet</small></span>
              <img data-photo-img alt="" src="<?= $cur !== '' ? e(img_url($cur)) : '' ?>"<?= $cur !== '' ? '' : ' hidden' ?>>
            </div>
            <div class="photo-pick-body">
              <label class="btn btn-primary btn-sm photo-pick-upload" for="<?= $fid ?>"><?= icon('upload') ?>Upload photo</label>
              <input class="visually-hidden" type="file" id="<?= $fid ?>" name="photo_file" accept="image/jpeg,image/png,image/webp" data-photo-input>
              <small class="d-block text-muted mt-2" data-photo-note>JPG, PNG or WebP. Large photos are shrunk before upload.</small>
              <label class="form-label mt-3 mb-1 small" for="<?= $fid ?>-pick">Or pick a saved photo</label>
              <select class="form-select form-select-sm" id="<?= $fid ?>-pick" name="photo_path" data-photo-select>
                <option value="">No photo</option>
                <?php if (str_starts_with($cur, 'https://')): ?><option value="<?= e($cur) ?>" selected>Current uploaded photo</option><?php endif ?>
                <?php foreach ($photos as $p): ?><option value="<?= e($p) ?>"<?= $cur === $p ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach ?>
              </select>
            </div>
          </div>
        </div>
        <div class="col-12"><span class="form-label d-block">Amenities</span><div class="amenity-picks">
          <?php foreach (AMENITIES as $code => [$ic, $label]): ?>
            <label class="amenity-pick"><input type="checkbox" name="amenities[]" value="<?= $code ?>"<?= in_array($code, $amen, true) ? ' checked' : '' ?>><span><?= icon($ic) ?><?= e($label) ?></span></label>
          <?php endforeach ?></div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary" type="submit"><?= icon('check2-circle') ?>Save</button></div>
    </form>
    <?php return ob_get_clean();
};
?>
<div class="a-toolbar">
  <div class="a-chips"><span class="chip"><?= icon('life-preserver') ?><?= count($boats) ?> boats</span><span class="chip"><?= icon('people') ?><?= number_format($seats) ?> active seats</span></div>
  <button class="btn btn-primary ms-auto" type="button" data-bs-toggle="modal" data-bs-target="#boat-new"><?= icon('plus-lg') ?>Add boat</button>
</div>

<div class="a-boat-grid">
  <?php foreach ($boats as $b): [$tone, $ic] = $statusTone[$b['status']]; ?>
    <article class="a-panel a-boat">
      <div class="position-relative"><?= photo($b['photo_path'], $b['name'], 800, 450) ?><span class="photo-badge"><?= icon($b['type'] === 'motorbanca' ? 'tsunami' : 'lightning-charge') ?><?= e(BOAT_TYPES[$b['type']] ?? $b['type']) ?></span></div>
      <div class="p-3">
        <div class="d-flex justify-content-between align-items-start gap-2"><h3 class="h6 fw-bold mb-1"><?= e($b['name']) ?></h3><?= pill($tone, ucfirst($b['status']), $ic) ?></div>
        <div class="small text-muted mb-2"><?= icon('patch-check') ?> <?= e($b['marina_reg_no']) ?></div>
        <div class="boat-stats boat-stats-sm">
          <div><?= icon('people') ?><strong><?= (int) $b['passenger_capacity'] ?></strong><span>seats</span></div>
          <div><?= icon('clock') ?><strong><?= (int) $b['schedules'] ?></strong><span>schedules</span></div>
          <div><?= icon('calendar-check') ?><strong><?= (int) $b['upcoming'] ?></strong><span>upcoming</span></div>
        </div>
        <?= amenity_icons($b['amenities']) ?>
        <button class="btn btn-sm btn-soft w-100 mt-3" type="button" data-bs-toggle="modal" data-bs-target="#boat-<?= (int) $b['id'] ?>"><?= icon('pencil-square') ?>Edit</button>
      </div>
    </article>
    <div class="modal fade" id="boat-<?= (int) $b['id'] ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><?= $boatForm($b) ?></div></div>
  <?php endforeach ?>
</div>
<div class="modal fade" id="boat-new" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><?= $boatForm(null) ?></div></div>
