<?php use App\Helpers\Ui; use App\Services\PermissionService; ?>
<?= Ui::pageHead(t('nav.reports')) ?>
<form class="filters" method="get" action="/admin/reports"><select name="cat" data-autosubmit aria-label="<?= e(t('ui.category')) ?>"><option value=""><?= e(t('ui.all_categories')) ?></option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)($_GET['cat'] ?? 0) === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></form>
<div class="report-grid">
<?php foreach ($codes as $c):
    if ($c === 'audit' && !PermissionService::has($u, 'system.audit')) { continue; }
    if ($c === 'contacts_restricted' && !PermissionService::has($u, 'report.restricted')) { continue; } ?>
  <div class="card report-card<?= $c === 'contacts_restricted' ? ' restricted' : '' ?>"><h3><?= $c === 'contacts_restricted' ? icon('lock') : '' ?><?= e(t('report.' . $c)) ?></h3><div class="actions">
    <?php foreach (['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $f => $l): ?><a class="btn btn-sm btn-ghost" href="/admin/reports/<?= e($c) ?>?format=<?= $f ?>&cat=<?= (int)($_GET['cat'] ?? 0) ?>"><?= icon('download') ?><span><?= $l ?></span></a><?php endforeach; ?>
  </div></div>
<?php endforeach; ?>
</div>
<p class="small muted"><?= e(t('report.restricted_note')) ?></p>
