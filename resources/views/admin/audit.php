<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('sys.audit'), t('sys.audit_total', ['n' => $total]), '<a class="btn btn-secondary" href="?verify=1">' . icon('shield') . '<span>' . e(t('sys.verify_chain')) . '</span></a> <a class="btn btn-ghost" href="/admin/reports/audit?format=csv">' . icon('download') . '<span>CSV</span></a>') ?>
<nav class="tabs"><a href="/admin/system"><?= e(t('sys.settings')) ?></a><a href="/admin/system/health"><?= e(t('sys.health')) ?></a><a class="active" href="/admin/system/audit"><?= e(t('sys.audit')) ?></a><a href="/admin/system/jobs"><?= e(t('sys.jobs')) ?></a><a href="/admin/system/backups"><?= e(t('sys.backups')) ?></a></nav>
<?php if ($chain): ?><div class="toast toast-<?= $chain['ok'] ? 'success' : 'error' ?>"><?= e($chain['ok'] ? t('sys.chain_ok', ['n' => $chain['checked']]) : t('sys.chain_broken', ['id' => $chain['broken_at']])) ?></div><?php endif; ?>
<form class="filters" method="get" action="/admin/system/audit"><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ui.search')) ?>" maxlength="60"><button class="btn btn-secondary" type="submit"><?= icon('search') ?></button></form>
<section class="card">
<?= Ui::table(['occurred_at' => t('ui.time'), 'actor' => t('ui.by'), 'action' => t('ui.action'), 'resource' => t('ui.resource'), 'outcome' => t('ui.result'), 'reason' => t('ui.reason')], $rows, fn($r, $k) => match ($k) {
    'occurred_at' => e(kl($r['occurred_at'], 'd M H:i:s')), 'actor' => e((string)($r['display_name'] ?? $r['actor_role'] ?? 'system')) . '<small class="d-block muted">' . e((string)$r['actor_role']) . '</small>',
    'action' => '<code>' . e($r['action']) . '</code>', 'resource' => e(trim($r['resource_type'] . ' ' . $r['resource_id'])), 'outcome' => '<span class="badge badge-' . ($r['outcome'] === 'success' ? 'ok' : 'warn') . '">' . e($r['outcome']) . '</span>',
    'reason' => e(mb_strimwidth((string)$r['reason'], 0, 100, '…')), default => null,
}) ?>
<?= Ui::pagination($page, $total, 100, '/admin/system/audit?q=' . rawurlencode($q)) ?>
</section>
