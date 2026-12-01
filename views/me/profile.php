<?php /** @var array $user @var array $errors @var array $old @var array $stats */ ?>
<div class="profile-hero card-sc">
  <span class="avatar avatar-lg"><?= e(initials($user['full_name'] ?: $user['email'])) ?></span>
  <div class="min-w-0">
    <h1><?= e($user['full_name'] ?: 'Passenger') ?></h1>
    <div class="meta"><span><?= icon('envelope') ?><?= e($user['email']) ?></span><span><?= icon('calendar-check') ?>Since <?= e(ph_time($user['created_at'], 'M Y')) ?></span></div>
  </div>
  <div class="profile-stats">
    <div><strong><?= (int) $stats['trips'] ?></strong><span><?= icon('ticket-perforated') ?> Trips</span></div>
    <div><strong><?= (int) $stats['seats'] ?></strong><span><?= icon('people') ?> Seats</span></div>
  </div>
</div>

<div class="row g-4 mt-1">
  <div class="col-lg-7">
    <form class="card-sc card-pad" method="post" action="/me/profile" novalidate>
      <?= csrf_field() ?>
      <h2 class="panel-title"><?= icon('person-lines-fill') ?>Personal details</h2>
      <p class="small text-muted mb-4"><?= icon('magic') ?> Used to fill your booking forms.</p>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="full_name"><?= icon('person') ?> Full name</label>
          <input class="form-control<?= invalid($errors, 'full_name') ?>" id="full_name" name="full_name" autocomplete="name" required value="<?= e($old['full_name'] ?? '') ?>">
          <?= field_error($errors, 'full_name') ?>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="mobile"><?= icon('phone') ?> Mobile</label>
          <input class="form-control<?= invalid($errors, 'mobile') ?>" id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" required value="<?= e($old['mobile'] ?? '') ?>">
          <?= field_error($errors, 'mobile') ?>
        </div>
        <div class="col-12">
          <label class="form-label" for="address"><?= icon('house') ?> Address</label>
          <input class="form-control<?= invalid($errors, 'address') ?>" id="address" name="address" autocomplete="street-address" maxlength="200" value="<?= e($old['address'] ?? '') ?>" placeholder="Barangay, town, province">
          <?= field_error($errors, 'address') ?>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="emergency_name"><?= icon('person-heart') ?> Emergency contact</label>
          <input class="form-control<?= invalid($errors, 'emergency_name') ?>" id="emergency_name" name="emergency_name" maxlength="100" value="<?= e($old['emergency_name'] ?? '') ?>">
          <?= field_error($errors, 'emergency_name') ?>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="emergency_mobile"><?= icon('telephone-plus') ?> Their mobile</label>
          <input class="form-control<?= invalid($errors, 'emergency_mobile') ?>" id="emergency_mobile" name="emergency_mobile" type="tel" inputmode="tel" value="<?= e($old['emergency_mobile'] ?? '') ?>">
          <?= field_error($errors, 'emergency_mobile') ?>
        </div>
        <div class="col-12"><button class="btn btn-primary" type="submit"><?= icon('check2-circle') ?>Save details</button></div>
      </div>
    </form>
  </div>
  <div class="col-lg-5">
    <form class="card-sc card-pad" id="security" method="post" action="/me/password" novalidate>
      <?= csrf_field() ?>
      <h2 class="panel-title"><?= icon('shield-lock') ?>Password</h2>
      <p class="small text-muted mb-4"><?= icon('key') ?> 8+ characters.</p>
      <?php foreach ([['current_password', 'Current password', 'current-password'], ['new_password', 'New password', 'new-password'], ['new_password_confirm', 'Confirm new', 'new-password']] as [$name, $label, $ac]): ?>
        <div class="mb-3">
          <label class="form-label" for="<?= $name ?>"><?= e($label) ?></label>
          <div class="pw-field input-icon"><?= icon('lock') ?>
            <input class="form-control" id="<?= $name ?>" name="<?= $name ?>" type="password" autocomplete="<?= $ac ?>" required>
            <button class="pw-toggle" type="button" data-toggle-password="<?= $name ?>" aria-label="Show password"><?= icon('eye') ?></button>
          </div>
        </div>
      <?php endforeach ?>
      <button class="btn btn-soft w-100" type="submit"><?= icon('arrow-repeat') ?>Change password</button>
    </form>
    <div class="card-sc card-pad mt-4">
      <h2 class="panel-title"><?= icon('shield-check') ?>Privacy</h2>
      <p class="small text-muted mb-3">Your details are used only for bookings and the Coast Guard manifest.</p>
      <a class="btn btn-light w-100" href="/me/help"><?= icon('trash3') ?>Ask to delete my account</a>
    </div>
  </div>
</div>
