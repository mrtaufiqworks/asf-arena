<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.amendments')) ?>
<section class="card">
<?= Ui::table(['created_at' => t('ui.date'), 'team' => t('ui.team'), 'player' => t('ui.player'), 'atype' => t('amend.type'), 'detail' => t('ui.detail'), 'status' => t('ui.status'), 'act' => ''], $rows, function ($r, $k) {
    $p = json_decode($r['payload_json'], true) ?: [];
    return match ($k) {
        'created_at' => e(kl($r['created_at'], 'd M H:i')),
        'player' => e((string)$r['full_name']),
        'atype' => e(t('amend.' . $r['atype'])),
        'detail' => e($r['atype'] === 'jersey' ? ('H' . ($p['home'] ?? '?') . ' / A' . ($p['away'] ?? '?')) : ($r['atype'] === 'position' ? (($p['primary'] ?? '') . ' ' . ($p['secondary'] ?? '')) : ($r['atype'] === 'contact' ? t('amend.contact_encrypted') : ''))) . '<small class="d-block muted">' . e($r['reason']) . '</small>',
        'status' => status_badge($r['status']) . ($r['decision_note'] ? '<small class="d-block muted">' . e($r['decision_note']) . '</small>' : ''),
        'act' => $r['status'] === 'pending' ? Ui::action('/admin/amendments/' . (int)$r['id'], t('ui.approve'), 'primary', ['size' => 'btn-sm', 'fields' => ['decision' => 'approve'], 'reason' => true]) . Ui::action('/admin/amendments/' . (int)$r['id'], t('ui.reject'), 'ghost', ['size' => 'btn-sm', 'fields' => ['decision' => 'reject'], 'reason' => true]) : '',
        default => null,
    };
}, t('amend.none')) ?>
</section>
