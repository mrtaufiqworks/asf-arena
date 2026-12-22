<section class="card center checkin-result <?= $ok ? 'ok' : 'bad' ?>">
  <span class="big-icon <?= $ok ? 'ok' : 'bad' ?>"><?= icon($ok ? 'check' : 'x') ?></span>
  <h1><?= e($message) ?></h1>
  <?php if (!$ok): ?><p class="muted"><?= e(t('checkin.see_marshal')) ?></p><?php endif; ?>
</section>
