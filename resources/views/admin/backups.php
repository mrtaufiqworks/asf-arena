<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('sys.backups'), t('sys.backup_help'), Ui::action('/admin/system/backups', t('sys.backup_now'), 'primary', ['icon' => 'download'])) ?>
<nav class="tabs"><a href="/admin/system"><?= e(t('sys.settings')) ?></a><a href="/admin/system/health"><?= e(t('sys.health')) ?></a><a href="/admin/system/audit"><?= e(t('sys.audit')) ?></a><a href="/admin/system/jobs"><?= e(t('sys.jobs')) ?></a><a class="active" href="/admin/system/backups"><?= e(t('sys.backups')) ?></a></nav>
<section class="card">
<?= Ui::table(['created_at' => t('ui.date'), 'file_name' => t('ui.file'), 'size_bytes' => t('ui.size'), 'status' => t('ui.status'), 'act' => ''], $rows, fn($r, $k) => match ($k) { 'created_at' => e(kl($r['created_at'])), 'size_bytes' => e(number_format($r['size_bytes'] / 1024, 0) . ' KB'), 'status' => status_badge(match ($r['status']) { 'verified' => 'verified', 'failed' => 'rejected', 'pruned' => 'removed', default => 'pending' }), 'act' => in_array($r['status'], ['verified', 'created'], true) ? '<a class="btn btn-sm btn-ghost" href="/admin/system/backups/' . (int)$r['id'] . '/download">' . icon('download') . '</a>' : '', default => null }, t('sys.no_backups')) ?>
</section>
<p class="small muted"><?= e(t('sys.restore_help')) ?></p>
