<?php use App\Helpers\Ui; $open = $window && $window['starts_at'] <= now_utc() && $window['ends_at'] >= now_utc(); ?>
<?= Ui::pageHead(t('nav.register_team'), $ed['name'] ?? '') ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('reg.slots')) ?></h2>
    <?php foreach ($cats as $c): $s = $slots[$c['id']]; ?>
      <div class="slot-row"><b><?= e($c['name']) ?></b><span class="muted"><?= e(t('home.born', ['year' => $c['birth_year']])) ?></span><?= Ui::progress($s['approved'], $s['max'], t('reg.remaining', ['n' => $s['remaining']])) ?></div>
    <?php endforeach; ?>
    <?php if (!$cats): echo Ui::empty(t('reg.no_edition'), 'flag'); endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('reg.how')) ?></h2>
    <ol class="steps">
      <li><?= e(t('reg.step1')) ?></li><li><?= e(t('reg.step2')) ?></li><li><?= e(t('reg.step3', ['fee' => money_rm($rules['fee_sen']), 'deposit' => money_rm($rules['deposit_sen'])])) ?></li><li><?= e(t('reg.step4')) ?></li><li><?= e(t('reg.step5')) ?></li>
    </ol>
    <p class="note"><?= icon('alert') ?><?= e(t('reg.non_refundable')) ?></p>
    <p><?= $window ? e(t('reg.window', ['from' => kl($window['starts_at']), 'to' => kl($window['ends_at'])])) : '' ?></p>
    <div class="actions">
      <?php if ($open): ?><a class="btn btn-primary" href="/signup"><?= icon('plus') ?><span><?= e(t('reg.create_account')) ?></span></a><?php else: ?><span class="badge badge-muted"><?= e(t('window.closed_team')) ?></span><?php endif; ?>
      <!--<a class="btn btn-ghost" href="/login"><?= e(t('nav.login')) ?></a>-->
    </div>
  </section>
</div>
