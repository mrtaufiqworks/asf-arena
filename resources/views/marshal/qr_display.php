<section class="qr-screen" data-qr-session="<?= (int)$s['id'] ?>">
  <header><h1><?= e(t('checkin.scan_here')) ?></h1><p><?= e($venue) ?> · <?= e(kl_today()) ?></p></header>
  <div class="qr-frame"><div class="qr-box" data-qr-live role="img" aria-label="<?= e(t('checkin.qr_title')) ?>"></div><div class="qr-ring"><span data-qr-countdown>10</span></div></div>
  <p class="qr-count"><?= icon('users') ?><span data-qr-count>0</span> <?= e(t('checkin.checked_in')) ?></p>
  <p class="qr-closed" data-qr-closed hidden><?= e(t('checkin.session_closed')) ?></p>
  <a class="btn btn-ghost" href="/marshal/checkin"><?= icon('x') ?><span><?= e(t('ui.close')) ?></span></a>
</section>
