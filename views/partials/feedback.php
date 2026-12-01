<?php $toastIcons = ['success' => 'check-circle-fill', 'error' => 'exclamation-octagon-fill', 'info' => 'info-circle-fill']; ?>
<div class="toast-stack" id="toastStack" aria-live="polite">
  <?php foreach (take_flashes() as [$type, $message]): ?>
    <div class="toast sc-toast sc-toast-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"
         data-bs-delay="<?= $type === 'error' ? 6000 : 2000 ?>">
      <div class="d-flex align-items-start gap-2 p-3">
        <?= icon($toastIcons[$type] ?? 'info-circle-fill', 'toast-icon') ?>
        <div class="flex-grow-1"><?= e($message) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  <?php endforeach ?>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body text-center p-4">
        <span class="icon-tile icon-tile-lg tone-red mb-3"><?= icon('exclamation-triangle') ?></span>
        <h2 class="h5 fw-semibold mb-2" id="confirmTitle">Are you sure?</h2>
        <p class="text-muted mb-0" id="confirmText"></p>
      </div>
      <div class="modal-footer border-0 px-4 pb-4 pt-0 gap-2 flex-nowrap">
        <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Go back</button>
        <button type="button" class="btn btn-danger flex-fill" id="confirmOk">Yes, continue</button>
      </div>
    </div>
  </div>
</div>
