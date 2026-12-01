<?php
/** @var array $user @var array $trip @var bool $open @var int $pax @var int $maxPax @var int $holdMinutes
 *  @var array $fares @var array $errors @var array $old @var string $key */
$ov = fn(int $i, string $k, string $default = '') => e($old['p'][$i][$k] ?? $default);
$fareIcons = ['regular' => 'person', 'student' => 'mortarboard', 'senior' => 'person-heart', 'pwd' => 'universal-access', 'child' => 'balloon', 'infant' => 'emoji-smile'];
?>
<div class="page-head">
  <a class="icon-btn" href="/me/book?from=<?= (int) $trip['origin_port_id'] ?>&to=<?= (int) $trip['destination_port_id'] ?>&date=<?= e(ph_time($trip['departure_at'], 'Y-m-d')) ?>" aria-label="Back to trips"><?= icon('arrow-left') ?></a>
  <div><h1>Passenger Details</h1><p><?= icon('check-circle-fill', 'text-success') ?> Trip · <?= icon('2-circle-fill', 'text-primary') ?> Passengers · <?= icon('3-circle') ?> Pay</p></div>
</div>

<?php if (!$open): ?>
  <div class="card-sc empty">
    <span class="icon-tile icon-tile-lg tone-amber"><?= icon('door-closed') ?></span>
    <h2>This trip is not open for online booking</h2>
    <p><?= (int) $trip['seats_left'] <= 0 ? 'It is sold out.' : 'Booking closed or the trip was changed.' ?></p>
    <a class="btn btn-primary" href="/me/book"><?= icon('calendar-plus') ?>Pick another trip</a>
  </div>
  <?php return; ?>
<?php endif ?>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="get" class="card-sc card-pad mb-3 d-flex align-items-center gap-3 flex-wrap" data-autosubmit>
      <span class="icon-tile"><?= icon('people') ?></span>
      <label class="fw-bold mb-0" for="pax-count">Passengers</label>
      <select class="form-select w-auto" id="pax-count" name="pax">
        <?php for ($i = 1; $i <= $maxPax; $i++): ?><option value="<?= $i ?>"<?= $i === $pax ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?>
      </select>
      <noscript><button class="btn btn-soft btn-sm" type="submit">Update</button></noscript>
      <span class="small text-muted ms-auto"><?= icon('info-circle') ?> <?= (int) $trip['seats_left'] ?> seats left</span>
    </form>

    <form method="post" action="/me/book/<?= (int) $trip['id'] ?>" id="bookForm" data-fare="<?= (int) $trip['fare_centavos'] ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="key" value="<?= e($key) ?>">
      <input type="hidden" name="pax" value="<?= $pax ?>">
      <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger d-flex gap-2"><?= icon('exclamation-octagon') ?><span><?= e($errors['form']) ?></span></div>
      <?php endif ?>

      <?php for ($i = 0; $i < $pax; $i++):
          $err = fn(string $k) => field_error($errors, "p{$i}.{$k}");
          $inv = fn(string $k) => invalid($errors, "p{$i}.{$k}");
          $sex = $old['p'][$i]['sex'] ?? '';
          $fareSel = $old['p'][$i]['fare_type'] ?? 'regular'; ?>
        <fieldset class="card-sc pax-card">
          <legend><span class="pax-no"><?= $i + 1 ?></span><?= $i === 0 ? 'Main passenger' : 'Passenger ' . ($i + 1) ?></legend>
          <div class="row g-3">
            <div class="col-md-7">
              <label class="form-label" for="p<?= $i ?>-name"><?= icon('person') ?> Full name</label>
              <input class="form-control<?= $inv('full_name') ?>" id="p<?= $i ?>-name" name="p[<?= $i ?>][full_name]" required maxlength="100"
                     autocomplete="<?= $i === 0 ? 'name' : 'off' ?>" value="<?= $ov($i, 'full_name', $i === 0 ? ($user['full_name'] ?? '') : '') ?>" placeholder="As on ID">
              <?= $err('full_name') ?>
            </div>
            <div class="col-md-5">
              <span class="form-label d-block"><?= icon('gender-ambiguous') ?> Sex</span>
              <div class="seg" role="radiogroup" aria-label="Sex of passenger <?= $i + 1 ?>">
                <input type="radio" class="btn-check" name="p[<?= $i ?>][sex]" id="p<?= $i ?>-m" value="M"<?= $sex === 'M' ? ' checked' : '' ?>>
                <label for="p<?= $i ?>-m"><?= icon('gender-male') ?>Male</label>
                <input type="radio" class="btn-check" name="p[<?= $i ?>][sex]" id="p<?= $i ?>-f" value="F"<?= $sex === 'F' ? ' checked' : '' ?>>
                <label for="p<?= $i ?>-f"><?= icon('gender-female') ?>Female</label>
              </div>
              <?= $err('sex') ?>
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label" for="p<?= $i ?>-birth"><?= icon('cake2') ?> Birthdate</label>
              <input class="form-control<?= $inv('birthdate') ?>" type="date" id="p<?= $i ?>-birth" name="p[<?= $i ?>][birthdate]" max="<?= date('Y-m-d') ?>" required value="<?= $ov($i, 'birthdate') ?>">
              <?= $err('birthdate') ?>
            </div>
            <div class="col-sm-6 col-md-4">
              <label class="form-label" for="p<?= $i ?>-fare"><?= icon('tags') ?> Fare type</label>
              <select class="form-select<?= $inv('fare_type') ?>" id="p<?= $i ?>-fare" name="p[<?= $i ?>][fare_type]" data-fare-select>
                <?php foreach ($fares as $f): ?>
                  <option value="<?= e($f['code']) ?>" data-discount="<?= e($f['discount_percent']) ?>" data-id="<?= $f['requires_id'] ? '1' : '0' ?>"<?= $fareSel === $f['code'] ? ' selected' : '' ?>>
                    <?= e($f['label']) ?><?= (float) $f['discount_percent'] > 0 ? ' · ' . ((float) $f['discount_percent'] >= 100 ? 'free' : '-' . rtrim(rtrim($f['discount_percent'], '0'), '.') . '%') : '' ?>
                  </option>
                <?php endforeach ?>
              </select>
              <?= $err('fare_type') ?>
            </div>
            <div class="col-md-4" data-id-field>
              <label class="form-label" for="p<?= $i ?>-id"><?= icon('person-vcard') ?> ID number</label>
              <input class="form-control<?= $inv('id_number') ?>" id="p<?= $i ?>-id" name="p[<?= $i ?>][id_number]" maxlength="50" value="<?= $ov($i, 'id_number') ?>" placeholder="School / OSCA / PWD ID">
              <?= $err('id_number') ?>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="p<?= $i ?>-nat"><?= icon('flag') ?> Nationality</label>
              <input class="form-control" id="p<?= $i ?>-nat" name="p[<?= $i ?>][nationality]" maxlength="50" value="<?= $ov($i, 'nationality', 'Filipino') ?>">
            </div>
          </div>
        </fieldset>
      <?php endfor ?>

      <fieldset class="card-sc pax-card">
        <legend><span class="pax-no"><?= icon('telephone') ?></span>Contact &amp; emergency</legend>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label" for="mobile"><?= icon('phone') ?> Mobile</label>
            <input class="form-control<?= invalid($errors, 'mobile') ?>" id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" required
                   value="<?= e($old['mobile'] ?? $user['mobile'] ?? '') ?>" placeholder="0917 123 4567">
            <?= field_error($errors, 'mobile') ?>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="em-name"><?= icon('person-heart') ?> Emergency contact</label>
            <input class="form-control" id="em-name" name="emergency_name" maxlength="100" value="<?= e($old['emergency_name'] ?? $user['emergency_name'] ?? '') ?>" placeholder="Name">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="em-mobile"><?= icon('telephone-plus') ?> Their mobile</label>
            <input class="form-control<?= invalid($errors, 'emergency_mobile') ?>" id="em-mobile" name="emergency_mobile" type="tel" inputmode="tel"
                   value="<?= e($old['emergency_mobile'] ?? $user['emergency_mobile'] ?? '') ?>" placeholder="0917 123 4567">
            <?= field_error($errors, 'emergency_mobile') ?>
          </div>
        </div>
      </fieldset>

      <div class="form-check consent-box">
        <input class="form-check-input<?= invalid($errors, 'consent') ?>" type="checkbox" id="consent" name="consent" value="1" required>
        <label class="form-check-label" for="consent"><?= icon('shield-lock') ?> Details are true and may go on the Coast Guard manifest (Data Privacy Act).</label>
        <?= field_error($errors, 'consent') ?>
      </div>
      <button class="btn btn-primary btn-lg w-100 mt-3 d-lg-none" type="submit"><?= icon('lock') ?>Hold seats · <span data-total-mirror></span></button>
    </form>
  </div>

  <div class="col-lg-4">
    <aside class="card-sc booking-summary">
      <?= photo($trip['photo_path'], $trip['boat_name'], 800, 450) ?>
      <div class="p-3 p-lg-4">
        <div class="route-title mb-1"><?= e($trip['origin_name']) ?> <?= icon('arrow-right') ?> <?= e($trip['destination_name']) ?></div>
        <div class="summary-facts">
          <span><?= icon('calendar-event') ?><?= e(ph_time($trip['departure_at'], 'D, M j')) ?></span>
          <span><?= icon('clock') ?><?= e(ph_time($trip['departure_at'], 'g:i A')) ?> - <?= e(ph_time($trip['arrival_at'], 'g:i A')) ?></span>
          <span><?= icon('life-preserver') ?><?= e($trip['boat_name']) ?></span>
        </div>
        <?= amenity_icons($trip['amenities']) ?>
        <div class="summary-row mt-3"><span><?= icon('cash') ?> Fare</span><strong><?= money($trip['fare_centavos']) ?></strong></div>
        <div class="summary-row"><span><?= icon('people') ?> Passengers</span><strong><?= $pax ?></strong></div>
        <div class="d-flex justify-content-between align-items-end mt-3">
          <span class="text-muted small">Estimated total</span>
          <span class="price fs-4" data-total><?= money((int) $trip['fare_centavos'] * $pax) ?></span>
        </div>
        <button class="btn btn-primary btn-lg w-100 mt-3 d-none d-lg-flex" type="submit" form="bookForm"><?= icon('lock') ?>Hold seats</button>
        <div class="summary-help mt-3">
          <div><?= icon('hourglass-split') ?><span>Held <?= $holdMinutes ?> min to pay</span></div>
          <div><?= icon('wallet2') ?><span>GCash · Maya · Card</span></div>
        </div>
      </div>
    </aside>
  </div>
</div>
