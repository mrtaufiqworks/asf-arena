<?php use App\Helpers\Ui; ?>
<section class="auth-card card wide">
  <h1><?= e(t('auth.signup_captain')) ?></h1>
  <p class="muted"><?= e(t('auth.signup_intro')) ?></p>
  <form method="post" action="/signup" enctype="multipart/form-data" class="form grid-2">
    <?= csrf_field() ?>
    <?= Ui::field('full_name', t('ui.full_name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper', 'autocomplete' => 'name', 'wide' => true]) ?>
    <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'placeholder' => '000000-00-0000', 'autocomplete' => 'off']) ?>
    <?= Ui::field('phone', t('ui.phone'), 'tel', ['required' => true, 'maxlength' => 16, 'data-format' => 'phone', 'autocomplete' => 'tel']) ?>
    <?= Ui::field('email', t('ui.email'), 'email', ['required' => true, 'maxlength' => 190, 'autocomplete' => 'email', 'wide' => true]) ?>
    <?= Ui::field('password', t('auth.password'), 'password', ['required' => true, 'minlength' => 12, 'maxlength' => 128, 'autocomplete' => 'new-password', 'help' => t('auth.password_rule')]) ?>
    <?= Ui::field('password_confirm', t('auth.password_confirm'), 'password', ['required' => true, 'maxlength' => 128, 'autocomplete' => 'new-password']) ?>
    <?= Ui::field('photo', t('auth.profile_photo'), 'file', ['required' => true, 'accept' => 'image/jpeg,image/png', 'help' => t('upload.image_hint'), 'wide' => true]) ?>
    <?= Ui::field('consent_data', t('consent.data_processing'), 'checkbox', ['required' => true]) ?>
    <?= Ui::field('consent_terms', t('consent.terms'), 'checkbox', ['required' => true]) ?>
    <p class="small muted wide"><a href="/privacy" target="_blank"><?= e(t('nav.privacy')) ?></a> · <a href="/terms" target="_blank"><?= e(t('nav.terms')) ?></a></p>
    <?= turnstile_field('wide') ?>
    <button class="btn btn-primary btn-block wide" type="submit"><?= icon('plus') ?><span><?= e(t('auth.create_account')) ?></span></button>
  </form>
  <nav class="auth-links"><a href="/login"><?= e(t('auth.have_account')) ?></a></nav>
</section>
