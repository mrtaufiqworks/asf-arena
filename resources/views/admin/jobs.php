<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('sys.jobs'), null, Ui::action('/admin/system/jobs/run', t('sys.run_now'), 'secondary', ['icon' => 'refresh'])) ?>
<nav class="tabs"><a href="/admin/system"><?= e(t('sys.settings')) ?></a><a href="/admin/system/health"><?= e(t('sys.health')) ?></a><a href="/admin/system/audit"><?= e(t('sys.audit')) ?></a><a class="active" href="/admin/system/jobs"><?= e(t('sys.jobs')) ?></a><a href="/admin/system/backups"><?= e(t('sys.backups')) ?></a></nav>
<section class="card"><h2><?= e(t('sys.integration_queue')) ?></h2>
<?= Ui::table(['id' => '#', 'kind' => t('ui.type'), 'target_ref' => t('ui.resource'), 'status' => t('ui.status'), 'attempts' => t('sys.attempts'), 'last_error' => t('sys.error'), 'act' => ''], $outbox, fn($r, $k) => match ($k) { 'status' => status_badge($r['status'] === 'failed' ? 'rejected' : 'pending'), 'target_ref' => '<code>' . e(substr($r['target_ref'], 0, 22)) . '…</code>', 'act' => $r['status'] === 'failed' ? Ui::action('/admin/system/jobs/' . (int)$r['id'] . '/retry', t('sys.retry'), 'ghost', ['size' => 'btn-sm']) : '', default => null }, t('sys.queue_empty')) ?>
</section>
<section class="card"><h2><?= e(t('sys.delivery_queue')) ?></h2>
<?= Ui::table(['id' => '#', 'channel' => t('ui.type'), 'template' => t('ui.template'), 'status' => t('ui.status'), 'attempts' => t('sys.attempts'), 'last_error' => t('sys.error')], $delivery, null, t('sys.queue_empty')) ?>
</section>
<section class="card"><h2><?= e(t('sys.job_runs')) ?></h2>
<?= Ui::table(['job' => t('ui.type'), 'started_at' => t('ui.time'), 'status' => t('ui.status'), 'note' => t('ui.note')], $runs, fn($r, $k) => $k === 'started_at' ? e(kl($r['started_at'], 'd M H:i:s')) : ($k === 'note' ? '<small>' . e(mb_strimwidth((string)$r['note'], 0, 120, '…')) . '</small>' : null), t('sys.no_runs')) ?>
</section>
