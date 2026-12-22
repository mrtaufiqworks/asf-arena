<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('auth.stepup'), t('auth.stepup_hint')) ?>
<section class="card narrow">
  <form method="post" action="/account/step-up" class="form"><?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <?= Ui::field('password', t('auth.password'), 'password', ['required' => true, 'autocomplete' => 'current-password', 'maxlength' => 128, 'autofocus' => true]) ?>
    <?php if ($mfa): ?><?= Ui::field('code', t('auth.code'), 'text', ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 20]) ?><?php endif; ?>
    <button class="btn btn-primary" type="submit"><?= icon('lock') ?><span><?= e(t('ui.confirm')) ?></span></button>
  </form>
</section>
