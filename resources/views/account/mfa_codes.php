<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('account.recovery_codes')) ?>
<section class="card narrow">
  <p class="note"><?= icon('alert') ?><?= e(t('account.recovery_once')) ?></p>
  <ul class="codes"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul>
  <a class="btn btn-primary" href="/"><?= e(t('ui.continue')) ?></a>
</section>
