<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('auth.mfa')) ?>
<section class="card narrow">
<?php if ($enabled): ?>
  <p><?= status_badge('active') ?> <?= e(t('account.mfa_on')) ?></p>
<?php else: ?>
  <ol class="steps"><li><?= e(t('account.mfa_step1')) ?></li><li><?= e(t('account.mfa_step2')) ?></li></ol>
  <div class="qr-box" data-qr-text="<?= e($uri) ?>" role="img" aria-label="QR"></div>
  <p class="small muted"><?= e(t('account.mfa_manual')) ?> <code class="secret"><?= e(chunk_split($secret, 4, ' ')) ?></code></p>
  <form method="post" action="/account/mfa" class="form inline"><?= csrf_field() ?>
    <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required class="code-input" aria-label="<?= e(t('auth.code')) ?>" placeholder="000000">
    <button class="btn btn-primary" type="submit"><?= e(t('ui.confirm')) ?></button>
  </form>
<?php endif; ?>
</section>
