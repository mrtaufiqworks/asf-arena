<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.reports'), null, '<a class="btn btn-secondary" href="/captain/team-sheet.pdf">' . icon('download') . '<span>' . e(t('report.team_sheet')) . '</span></a> <a class="btn btn-ghost" href="/certificates">' . icon('trophy') . '<span>' . e(t('nav.certificates')) . '</span></a>') ?>
<div class="report-grid">
<?php foreach ($codes as $c): ?>
  <div class="card report-card"><h3><?= e(t('report.' . $c)) ?></h3><div class="actions">
    <?php foreach (['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $f => $l): ?><a class="btn btn-sm btn-ghost" href="/captain/reports/<?= e($c) ?>?format=<?= $f ?>"><?= icon('download') ?><span><?= $l ?></span></a><?php endforeach; ?>
  </div></div>
<?php endforeach; ?>
</div>
