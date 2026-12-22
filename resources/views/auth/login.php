<?php use App\Helpers\Ui; ?>
<section class="auth-card card">
  <h1><?= e(t('auth.login')) ?></h1>
  <form method="post" action="/login" class="form" novalidate>
    <?= csrf_field() ?>
    <?= Ui::field('email', t('ui.email'), 'email', ['required' => true, 'autocomplete' => 'username', 'autofocus' => true, 'maxlength' => 190]) ?>
    <?= Ui::field('password', t('auth.password'), 'password', ['required' => true, 'autocomplete' => 'current-password', 'maxlength' => 128]) ?>
    <?= turnstile_field() ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('lock') ?><span><?= e(t('auth.login')) ?></span></button>
  </form>
  <nav class="auth-links"><a href="/forgot"><?= e(t('auth.forgot')) ?></a><a href="/signup"><?= e(t('auth.signup_captain')) ?></a></nav>
  <details class="auth-more"><summary><?= e(t('auth.resend_verification')) ?></summary>
    <form method="post" action="/verify/resend" class="form inline"><?= csrf_field() ?><input type="email" name="email" required maxlength="190" placeholder="<?= e(t('ui.email')) ?>" aria-label="<?= e(t('ui.email')) ?>"><button class="btn btn-secondary btn-sm" type="submit"><?= e(t('ui.send')) ?></button></form>
  </details>
</section>
