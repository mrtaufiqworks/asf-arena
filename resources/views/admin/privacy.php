<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.privacy'), t('privacy.retention_summary', ['doc' => $retention['doc'], 'priv' => $retention['priv']])) ?>
<?php if ($viewed): ?><section class="card"><h2><?= e(t('privacy.details')) ?> #<?= (int)$viewed['id'] ?></h2><p class="prewrap"><?= e($viewed['text']) ?></p></section><?php endif; ?>
<section class="card">
<?= Ui::table(['created_at' => t('ui.date'), 'full_name' => t('ui.name'), 'rtype' => t('privacy.type'), 'status' => t('ui.status'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
    'created_at' => e(kl($r['created_at'], 'd M Y')), 'rtype' => e(t('privacy.' . $r['rtype'])), 'status' => status_badge($r['status'] === 'open' ? 'pending' : 'closed') . ($r['outcome_note'] ? '<small class="d-block muted">' . e($r['outcome_note']) . '</small>' : ''),
    'act' => $r['status'] === 'open' ? '<a class="btn btn-sm btn-ghost" href="?view=' . (int)$r['id'] . '">' . icon('eye') . '</a>' . Ui::action('/admin/privacy/' . (int)$r['id'] . '/close', t('privacy.close'), 'secondary', ['size' => 'btn-sm', 'reason' => t('privacy.outcome')]) . ($r['rtype'] === 'deletion' ? Ui::action('/admin/privacy/' . (int)$r['id'] . '/close', t('privacy.execute_deletion'), 'danger', ['size' => 'btn-sm', 'reason' => t('privacy.outcome'), 'fields' => ['execute_deletion' => 1], 'confirm' => t('privacy.execute_confirm')]) : '') : '',
    default => null,
}, t('privacy.none')) ?>
</section>
