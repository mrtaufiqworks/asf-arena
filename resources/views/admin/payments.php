<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.payments')) ?>
<?= Ui::tabs(['pending' => [t('status.pending'), '?status=pending'], 'approved' => [t('status.approved'), '?status=approved'], 'rejected' => [t('status.rejected'), '?status=rejected']], $status) ?>
<section class="card">
<?= Ui::table(['submitted_at' => t('ui.date'), 'team' => t('ui.team'), 'kind' => t('pay.kind'), 'amount_sen' => t('pay.amount'), 'ref' => t('pay.reference'), 'docs' => t('pay.evidence'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
    'submitted_at' => e(kl($r['submitted_at'], 'd M H:i')),
    'kind' => e(t('pay.kind_' . $r['kind'])) . '<small class="d-block muted">' . e(t('pay.' . $r['method'])) . '</small>',
    'amount_sen' => '<b>' . e(money_rm($r['amount_sen'])) . '</b>',
    'ref' => e((string)$r['reference_text']),
    'docs' => implode(' ', array_map(fn($d) => '<a class="btn btn-sm btn-ghost" href="/admin/documents/' . (int)$d['id'] . '" target="_blank" rel="noopener">' . icon($d['mime'] === 'application/pdf' ? 'file' : 'image') . '</a>', $r['docs'])),
    'act' => $r['status'] === 'pending'
        ? Ui::action('/admin/payments/' . (int)$r['id'], t('pay.verify'), 'primary', ['size' => 'btn-sm', 'fields' => ['decision' => 'approve'], 'confirm' => t('pay.verify_confirm', ['amount' => money_rm($r['amount_sen'])])]) . Ui::action('/admin/payments/' . (int)$r['id'], t('ui.reject'), 'ghost', ['size' => 'btn-sm', 'fields' => ['decision' => 'reject'], 'reason' => true])
        : status_badge($r['status']) . ($r['receipt_no'] ? ' <a href="/admin/payments/' . (int)$r['id'] . '/receipt">' . e($r['receipt_no']) . '</a>' : '') . ($r['review_note'] ? '<small class="d-block muted">' . e($r['review_note']) . '</small>' : ''),
    default => null,
}, t('pay.none')) ?>
</section>
<section class="card">
  <h2><?= e(t('pay.refunds')) ?></h2>
  <?= Ui::table(['created_at' => t('ui.date'), 'team' => t('ui.team'), 'source_type' => t('ui.type'), 'amount_sen' => t('pay.amount'), 'status' => t('ui.status'), 'act' => ''], $refunds, fn($r, $k) => match ($k) { 'created_at' => e(kl($r['created_at'], 'd M Y')), 'amount_sen' => e(money_rm($r['amount_sen'])), 'status' => status_badge($r['status'] === 'processed' ? 'paid' : 'pending'), 'act' => $r['status'] === 'pending' ? Ui::action('/admin/refunds/' . (int)$r['id'] . '/processed', t('pay.mark_refunded'), 'secondary', ['size' => 'btn-sm', 'reason' => t('pay.refund_ref')]) : e((string)$r['note']), default => null }, t('pay.no_refunds')) ?>
</section>
