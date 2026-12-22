<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.payments')) ?>
<div class="kpi-row">
  <?= Ui::kpi(t('pay.fee'), money_rm($sum['fee']), 'wallet') ?>
  <?= Ui::kpi(t('pay.paid'), money_rm($sum['paid_fees']), 'check', null, 'ok') ?>
  <?= Ui::kpi(t('pay.outstanding'), money_rm($sum['outstanding']), 'alert', null, $sum['outstanding'] ? 'warn' : 'ok') ?>
  <?= Ui::kpi(t('pay.fines'), money_rm($sum['fines_outstanding']), 'card', null, $sum['fines_outstanding'] ? 'warn' : '') ?>
</div>
<?php if ($team['balance_deadline']): ?><p class="note"><?= icon('clock') ?><?= e(t('pay.deadline', ['date' => kl($team['balance_deadline'], 'd M Y')])) ?></p><?php endif; ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('pay.submit')) ?></h2>
    <?php if ($bank !== ''): ?><div class="bank"><?= nl2br(e($bank)) ?></div><?php endif; ?>
    <?php if ($qr !== '' && preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $qr)): ?><img class="pay-qr" src="<?= e($qr) ?>" alt="<?= e(t('pay.qr')) ?>" width="160" height="160"><?php endif; ?>
    <form method="post" action="/captain/payments" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= e($idem) ?>">
      <?= Ui::field('kind', t('pay.kind'), 'select', ['required' => true, 'options' => ['balance' => t('pay.kind_balance'), 'deposit' => t('pay.kind_deposit'), 'full' => t('pay.kind_full'), 'fine' => t('pay.kind_fine')], 'no_blank' => true]) ?>
      <?php $openFines = array_filter($fines, fn($f) => $f['status'] === 'outstanding'); if ($openFines): ?>
      <?= Ui::field('fine_id', t('pay.fine_ref'), 'select', ['options' => array_combine(array_column($openFines, 'id'), array_map(fn($f) => money_rm($f['amount_sen']) . ' — ' . $f['reason'], $openFines))]) ?>
      <?php endif; ?>
      <?= Ui::field('amount', t('pay.amount_rm'), 'text', ['required' => true, 'inputmode' => 'decimal', 'pattern' => '\d{1,9}(\.\d{1,2})?', 'value' => $sum['outstanding'] ? money_input($sum['outstanding']) : '']) ?>
      <?= Ui::field('method', t('pay.method'), 'select', ['required' => true, 'options' => ['bank' => t('pay.bank'), 'qr' => t('pay.qr')], 'no_blank' => true]) ?>
      <?= Ui::field('reference', t('pay.reference'), 'text', ['maxlength' => 80]) ?>
      <?= Ui::field('evidence[]', t('pay.evidence'), 'file', ['required' => true, 'multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png', 'help' => t('pay.evidence_help')]) ?>
      <button class="btn btn-primary" type="submit"><?= icon('upload') ?><span><?= e(t('ui.submit')) ?></span></button>
    </form>
  </section>
  <section class="card">
    <h2><?= e(t('pay.history')) ?></h2>
    <?= Ui::table(['submitted_at' => t('ui.date'), 'kind' => t('pay.kind'), 'amount_sen' => t('pay.amount'), 'status' => t('ui.status'), 'receipt' => t('pay.receipt')], $subs, function ($r, $k) {
        return match ($k) {
            'submitted_at' => e(kl($r['submitted_at'], 'd M Y')),
            'kind' => e(t('pay.kind_' . $r['kind'])),
            'amount_sen' => e(money_rm($r['amount_sen'])),
            'status' => status_badge($r['status']) . ($r['review_note'] && $r['status'] === 'rejected' ? '<small class="muted d-block">' . e($r['review_note']) . '</small>' : ''),
            'receipt' => $r['receipt_id'] ? '<a href="/captain/receipts/' . (int)$r['receipt_id'] . '">' . icon('download') . e($r['receipt_no']) . '</a>' : '—',
            default => null,
        };
    }, t('pay.none')) ?>
    <?php if ($fines): ?><h3><?= e(t('pay.fines')) ?></h3><?= Ui::table(['reason' => t('ui.reason'), 'amount_sen' => t('pay.amount'), 'status' => t('ui.status')], $fines, fn($r, $k) => $k === 'amount_sen' ? e(money_rm($r['amount_sen'])) : ($k === 'status' ? status_badge($r['status']) : null)) ?><?php endif; ?>
    <details><summary><?= e(t('pay.ledger')) ?></summary><?= Ui::table(['created_at' => t('ui.date'), 'entry_type' => t('pay.entry'), 'amount_sen' => t('pay.amount'), 'note' => t('ui.note')], $ledger, fn($r, $k) => $k === 'amount_sen' ? e(money_rm($r['amount_sen'])) : ($k === 'created_at' ? e(kl($r['created_at'], 'd M Y')) : ($k === 'entry_type' ? e(t('ledger.' . $r['entry_type'])) : null))) ?></details>
  </section>
</div>
