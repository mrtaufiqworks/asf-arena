<?php use App\Helpers\Ui; use App\Helpers\MyKad; use App\Helpers\Phone; ?>
<?= Ui::pageHead($name, t('class.' . $reg['classification']), $private ? '' : '<a class="btn btn-secondary" href="?reveal=1">' . icon('eye') . '<span>' . e(t('player.reveal')) . '</span></a>') ?>
<div class="two-col">
  <section class="card">
    <?= Ui::dl([
        t('ui.status') => status_badge($reg['status']), t('player.eligibility') => status_badge($reg['eligibility_status']),
        t('player.jersey_home') => '#' . (int)$reg['jersey_home'], t('player.jersey_away') => '#' . (int)$reg['jersey_away'],
        t('player.original_school') => e($school), t('player.spm_year') => (int)$reg['spm_year'],
        t('player.position_primary') => e((string)($reg['position_primary'] ?? '—')), t('consent.publication') => (int)$reg['publish_consent'] ? e(t('ui.yes')) : e(t('ui.no')),
    ]) ?>
  </section>
  <section class="card">
    <h2><?= e(t('player.private')) ?></h2>
    <?php if (!$private): ?>
      <p class="muted"><?= icon('lock') ?><?= e(t('player.private_masked')) ?></p>
    <?php else: ?>
      <?= Ui::dl([
          t('ui.mykad') => e($private['mykad'] ? MyKad::format($private['mykad']) : '—'), t('ui.phone') => e($private['phone'] ? Phone::format($private['phone']) : '—'),
          t('ui.email') => e((string)$private['email']), t('player.spm_no') => e((string)($private['spm_no'] ?? '—')),
          t('player.emergency_name') => e((string)($private['emergency_name'] ?? '—')), t('player.emergency_phone') => e(!empty($private['emergency_phone']) ? Phone::format($private['emergency_phone']) : '—'),
          t('player.health') => e(t('health.' . ($private['health_declaration'] ?? 'fit'))),
      ]) ?>
      <p class="small muted"><?= e(t('player.access_logged')) ?></p>
    <?php endif; ?>
    <p class="small muted"><?= icon('lock') ?><?= e(t('player.documents_admin_only')) ?></p>
  </section>
</div>
