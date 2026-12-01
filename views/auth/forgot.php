<h1 class="h4 fw-bold mb-1">Forgot password</h1>
<p class="text-muted mb-4"><?= icon('envelope-paper') ?> We email you a reset link.</p>
<form method="post" action="/forgot" novalidate data-check>
  <?= csrf_field() ?>
  <div class="mb-4">
    <label class="form-label" for="email">Email</label>
    <div class="input-icon"><?= icon('envelope') ?>
      <input class="form-control" id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required autofocus>
    </div>
  </div>
  <button class="btn btn-primary btn-lg w-100" type="submit"><?= icon('send') ?>Send reset link</button>
</form>
<p class="text-center text-muted mt-4 mb-0"><a href="/login" class="fw-semibold"><?= icon('arrow-left') ?> Back to login</a></p>
