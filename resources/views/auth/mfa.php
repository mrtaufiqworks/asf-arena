<section class="auth-card card">
  <span class="big-icon"><?= icon('key') ?></span>
  <h1><?= e(t('auth.mfa')) ?></h1>
  <p class="muted"><?= e(t('auth.mfa_prompt')) ?></p>
  <form method="post" action="/login/mfa" class="form">
    <?= csrf_field() ?>
    <div class="field"><label for="code"><?= e(t('auth.code')) ?></label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus class="code-input"></div>
    <button class="btn btn-primary btn-block" type="submit"><?= e(t('ui.continue')) ?></button>
  </form>
  <p class="muted small"><?= e(t('auth.mfa_recovery_hint')) ?></p>
</section>
