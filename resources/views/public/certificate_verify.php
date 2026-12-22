<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('cert.verify_title')) ?>
<section class="card center narrow">
<?php if ($cert && $cert['status'] === 'published'): ?>
  <span class="big-icon ok"><?= icon('check') ?></span>
  <h2><?= e(t('cert.valid')) ?></h2>
  <?= Ui::dl([t('cert.holder') => e($cert['full_name']), t('cert.title') => e($cert['title']), t('ui.edition') => e($cert['edition']), t('cert.issued') => e(kl($cert['issued_at'], 'd M Y'))]) ?>
<?php else: ?>
  <span class="big-icon bad"><?= icon('x') ?></span>
  <h2><?= e(t('cert.invalid')) ?></h2>
<?php endif; ?>
</section>
