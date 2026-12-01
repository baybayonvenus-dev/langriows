<?php /** Contact form fields. Needs $errors, $old; $hideIdentity hides name and email (signed-in passengers). */ ?>
<?php if (isset($errors['form'])): ?>
  <div class="alert alert-danger d-flex gap-2"><?= icon('exclamation-octagon') ?><span><?= e($errors['form']) ?></span></div>
<?php endif ?>
<div class="row g-3">
  <?php if (empty($hideIdentity)): ?>
    <div class="col-sm-6">
      <label class="form-label" for="c-name"><?= icon('person') ?> Name</label>
      <input class="form-control<?= invalid($errors, 'name') ?>" id="c-name" name="name" autocomplete="name" required maxlength="100" value="<?= e($old['name'] ?? '') ?>">
      <?= field_error($errors, 'name') ?>
    </div>
    <div class="col-sm-6">
      <label class="form-label" for="c-email"><?= icon('envelope') ?> Email</label>
      <input class="form-control<?= invalid($errors, 'email') ?>" id="c-email" name="email" type="email" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>">
      <?= field_error($errors, 'email') ?>
    </div>
  <?php endif ?>
  <div class="col-sm-6">
    <label class="form-label" for="c-subject"><?= icon('tag') ?> Topic</label>
    <select class="form-select<?= invalid($errors, 'subject') ?>" id="c-subject" name="subject" required>
      <option value="">Choose a topic</option>
      <?php foreach (CONTACT_SUBJECTS as $s): ?><option<?= ($old['subject'] ?? '') === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach ?>
    </select>
    <?= field_error($errors, 'subject') ?>
  </div>
  <div class="col-sm-6">
    <label class="form-label" for="c-ref"><?= icon('ticket-perforated') ?> Booking ref <span class="text-muted fw-normal">(optional)</span></label>
    <input class="form-control<?= invalid($errors, 'booking_ref') ?>" id="c-ref" name="booking_ref" placeholder="SC-7K3PQ9" maxlength="9" value="<?= e($old['booking_ref'] ?? '') ?>">
    <?= field_error($errors, 'booking_ref') ?>
  </div>
  <div class="col-12">
    <label class="form-label" for="c-message"><?= icon('chat-text') ?> Message</label>
    <textarea class="form-control<?= invalid($errors, 'message') ?>" id="c-message" name="message" rows="5" required maxlength="3000"><?= e($old['message'] ?? '') ?></textarea>
    <?= field_error($errors, 'message') ?>
  </div>
  <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="col-12">
    <button class="btn btn-primary btn-lg" type="submit"><?= icon('send') ?>Send message</button>
  </div>
</div>
