<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.account')) ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('account.profile')) ?></h2>
    <?= Ui::dl([t('ui.name') => e($u['display_name']), t('ui.role') => e(t('role.' . $u['role'])), t('ui.email') => e(mask_email((string)($contact['email'] ?? $u['email_hint']))), t('auth.mfa') => (int)$u['mfa_enabled'] ? status_badge('active') : '<a href="/account/mfa">' . e(t('account.enable_mfa')) . '</a>', t('account.last_login') => e(kl($u['last_login_at']))]) ?>
    <form method="post" action="/account" class="form inline"><?= csrf_field() ?>
      <?= Ui::field('locale', t('ui.language'), 'select', ['options' => ['ms' => 'Bahasa Melayu', 'en' => 'English'], 'value' => $u['locale'], 'no_blank' => true]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
  </section>
  <section class="card">
    <h2><?= e(t('account.change_password')) ?></h2>
    <form method="post" action="/account/password" class="form"><?= csrf_field() ?>
      <?= Ui::field('current_password', t('auth.current_password'), 'password', ['required' => true, 'autocomplete' => 'current-password', 'maxlength' => 128]) ?>
      <?= Ui::field('password', t('auth.new_password'), 'password', ['required' => true, 'minlength' => 12, 'maxlength' => 128, 'autocomplete' => 'new-password', 'help' => t('auth.password_rule')]) ?>
      <?= Ui::field('password_confirm', t('auth.password_confirm'), 'password', ['required' => true, 'maxlength' => 128, 'autocomplete' => 'new-password']) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
    <h2><?= e(t('account.notifications')) ?></h2>
    <div class="actions"><button class="btn btn-secondary" type="button" data-push-enable><?= icon('bell') ?><span><?= e(t('account.enable_push')) ?></span></button><button class="btn btn-ghost" type="button" data-sound-toggle><?= icon('bell') ?><span><?= e(t('live.sound')) ?></span></button></div>
    <p class="small muted" data-push-status></p>
  </section>
</div>
