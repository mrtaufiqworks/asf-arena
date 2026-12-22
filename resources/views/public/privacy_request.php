<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.data_request'), t('privacy.intro')) ?>
<section class="card narrow">
<?php if ($verified): ?>
  <form method="post" action="/privacy-request" class="form"><?= csrf_field() ?>
    <?= Ui::field('rtype', t('privacy.type'), 'select', ['required' => true, 'options' => ['correction' => t('privacy.correction'), 'deletion' => t('privacy.deletion'), 'access' => t('privacy.access')], 'no_blank' => true]) ?>
    <?= Ui::field('details', t('privacy.details'), 'textarea', ['required' => true, 'maxlength' => 2000, 'rows' => 5]) ?>
    <button class="btn btn-primary" type="submit"><?= e(t('ui.submit')) ?></button>
  </form>
<?php elseif ($step === 'verify'): ?>
  <form method="post" action="/certificates/verify" class="form"><?= csrf_field() ?><input type="hidden" name="return" value="privacy">
    <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'autocomplete' => 'off', 'value' => '']) ?>
    <?= Ui::field('code', t('cert.otp'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 6, 'autocomplete' => 'one-time-code', 'value' => '']) ?>
    <button class="btn btn-primary btn-block" type="submit"><?= e(t('ui.continue')) ?></button>
  </form>
<?php else: ?>
  <p class="small muted"><?= e(t('privacy.verify_first')) ?></p>
  <form method="post" action="/certificates/request" class="form"><?= csrf_field() ?><input type="hidden" name="return" value="privacy">
    <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'autocomplete' => 'off', 'value' => '']) ?>
    <?= turnstile_field() ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('mail') ?><span><?= e(t('cert.send_code')) ?></span></button>
  </form>
<?php endif; ?>
</section>
