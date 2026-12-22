<?php use App\Helpers\Ui; $bad = count(array_filter($checks, fn($c) => $c['level'] === 'error')); $warn = count(array_filter($checks, fn($c) => $c['level'] === 'warn')); ?>
<?= Ui::pageHead(t('sys.health'), t('sys.health_summary', ['bad' => $bad, 'warn' => $warn]), '<a class="btn btn-secondary" href="?probe=1">' . icon('refresh') . '<span>' . e(t('sys.probe')) . '</span></a>') ?>
<nav class="tabs"><a href="/admin/system"><?= e(t('sys.settings')) ?></a><a class="active" href="/admin/system/health"><?= e(t('sys.health')) ?></a><a href="/admin/system/audit"><?= e(t('sys.audit')) ?></a><a href="/admin/system/jobs"><?= e(t('sys.jobs')) ?></a><a href="/admin/system/backups"><?= e(t('sys.backups')) ?></a></nav>
<section class="card">
<?= Ui::table(['name' => t('sys.check'), 'level' => t('ui.status'), 'detail' => t('ui.detail')], $checks, fn($r, $k) => $k === 'level' ? '<span class="badge badge-' . ($r['level'] === 'ok' ? 'ok' : ($r['level'] === 'warn' ? 'warn' : 'bad')) . '">' . e(strtoupper($r['level'])) . '</span>' : null) ?>
</section>
