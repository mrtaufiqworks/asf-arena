<?php use App\Core\View; ?>
<section class="auth-card card wide">
  <p class="eyebrow"><?= e(t('invite.join_for')) ?></p>
  <h1><?= e($team['name']) ?></h1>
  <p class="muted"><?= e($school) ?></p>
  <form method="post" action="/join/<?= e($token) ?>" enctype="multipart/form-data" class="form">
    <?= csrf_field() ?>
    <?= View::partial('partials/player_fields', ['mode' => 'invite', 'reg' => null, 'schools' => $schools]) ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?><span><?= e(t('ui.submit')) ?></span></button>
  </form>
  <p class="small muted"><a href="/privacy" target="_blank"><?= e(t('nav.privacy')) ?></a></p>
</section>
