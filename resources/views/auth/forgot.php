<?php use App\Helpers\Ui; ?>
<section class="auth-card card">
  <h1><?= e(t('auth.forgot')) ?></h1>
  <p class="muted"><?= e(t('auth.forgot_hint')) ?></p>
  <form method="post" action="/forgot" class="form"><?= csrf_field() ?><?= Ui::field('email', t('ui.email'), 'email', ['required' => true, 'autocomplete' => 'email', 'maxlength' => 190, 'autofocus' => true]) ?><?= turnstile_field() ?><button class="btn btn-primary btn-block" type="submit"><?= e(t('ui.send')) ?></button></form>
  <nav class="auth-links"><a href="/login"><?= e(t('nav.login')) ?></a></nav>
</section>
