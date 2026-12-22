<section class="checkin card" data-checkin data-remaining="<?= (int)$remaining ?>">
  <div class="countdown" aria-live="polite"><span data-countdown><?= (int)$remaining ?></span><small><?= e(t('checkin.seconds')) ?></small></div>
  <h1><?= e(t('checkin.title')) ?></h1>
  <div class="ck-step" data-step="locate">
    <span class="big-icon"><?= icon('pin') ?></span>
    <p data-locate-msg><?= e(t('checkin.locating')) ?></p>
    <button class="btn btn-primary btn-block" type="button" data-locate-retry hidden><?= icon('pin') ?><span><?= e(t('checkin.allow_location')) ?></span></button>
  </div>
  <form class="ck-step form" data-step="ic" method="post" action="/checkin/submit" hidden autocomplete="off">
    <?= csrf_field() ?>
    <label for="mykad"><?= e(t('checkin.enter_mykad')) ?></label>
    <input id="mykad" name="mykad" inputmode="numeric" maxlength="14" data-format="mykad" required placeholder="000000-00-0000" class="code-input" autocomplete="off">
    <button class="btn btn-gold btn-block" type="submit"><?= icon('check') ?><span><?= e(t('checkin.submit')) ?></span></button>
  </form>
  <p class="small muted"><?= e(t('checkin.privacy_note')) ?></p>
</section>
