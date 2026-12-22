<?php use App\Helpers\Ui; ?>
<section class="auth-card card">
  <h1><?= e($title) ?></h1>
  <?php if (!$valid): ?>
    <p class="muted"><?= e(t('auth.token_invalid')) ?></p><a class="btn btn-primary" href="/forgot"><?= e(t('auth.forgot')) ?></a>
  <?php else: ?>
  <form method="post" action="/<?= $purpose === 'invite' ? 'invite' : 'reset' ?>/<?= e($token) ?>" class="form">
    <?= csrf_field() ?>
    <?= Ui::field('password', t('auth.new_password'), 'password', ['required' => true, 'minlength' => 12, 'maxlength' => 128, 'autocomplete' => 'new-password', 'help' => t('auth.password_rule')]) ?>
    <?= Ui::field('password_confirm', t('auth.password_confirm'), 'password', ['required' => true, 'maxlength' => 128, 'autocomplete' => 'new-password']) ?>
    <button class="btn btn-primary btn-block" type="submit"><?= e(t('ui.save')) ?></button>
  </form>
  <?php endif; ?>
</section>
