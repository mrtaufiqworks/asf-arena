<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead($snap['home']['name'] . ' v ' . $snap['away']['name'], t('status.' . $m['status']) . ' · #' . $m['match_no'], '<a class="btn btn-ghost" href="/match/' . e($m['public_id']) . '">' . icon('eye') . '<span>' . e(t('ui.public_view')) . '</span></a>') ?>
<div class="scoreline"><span><?= e($snap['home']['name']) ?></span><b><?= (int)$snap['home']['score'] ?> – <?= (int)$snap['away']['score'] ?></b><span><?= e($snap['away']['name']) ?></span><?php if ($snap['home']['so'] !== null): ?><small>(<?= (int)$snap['home']['so'] ?>–<?= (int)$snap['away']['so'] ?> <?= e(t('match.pens')) ?>)</small><?php endif; ?></div>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('lineup.title')) ?></h2>
    <?php if (!$lineup): ?><p class="muted"><?= e(t('lineup.not_submitted')) ?></p><?php else: ?>
      <p><?= e(t('lineup.version', ['v' => $lineup['version']])) ?> <?= status_badge($lineup['status']) ?></p>
      <ul class="roster"><?php foreach ($names as $p): ?><li><span class="num"><?= (int)$p['jersey'] ?></span><?= e($p['full_name']) ?><?= (int)$p['id'] === (int)$lineup['goalkeeper_registration_id'] ? ' <abbr title="' . e(t('match.goalkeeper')) . '">GK</abbr>' : '' ?></li><?php endforeach; ?></ul>
      <p class="small muted"><?= e(t('lineup.subs_auto')) ?></p>
      <?php if ($lineup['status'] === 'submitted'): ?>
      <div class="actions">
        <form method="post" action="/captain/lineups/<?= (int)$lineup['id'] ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="decision" value="confirm"><button class="btn btn-primary" type="submit"><?= icon('check') ?><span><?= e(t('lineup.confirm')) ?></span></button></form>
        <form method="post" action="/captain/lineups/<?= (int)$lineup['id'] ?>" class="inline-form" data-reason="<?= e(t('lineup.reject_reason')) ?>" data-reason-field="note" data-confirm="<?= e(t('lineup.reject')) ?>"><?= csrf_field() ?><input type="hidden" name="decision" value="reject"><button class="btn btn-danger" type="submit"><?= icon('x') ?><span><?= e(t('lineup.reject')) ?></span></button></form>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('result.title')) ?></h2>
    <?php if ($m['status'] === 'awaiting_result'): ?>
      <?php if ($confirmed): ?><p><?= status_badge($confirmed['decision'] === 'confirm' ? 'confirmed' : 'disputed') ?></p><?php else: ?>
      <div class="actions">
        <form method="post" action="/captain/matches/<?= (int)$m['id'] ?>/result" class="inline-form" data-confirm="<?= e(t('result.confirm_prompt')) ?>"><?= csrf_field() ?><input type="hidden" name="decision" value="confirm"><button class="btn btn-primary" type="submit"><?= icon('check') ?><span><?= e(t('result.confirm')) ?></span></button></form>
        <form method="post" action="/captain/matches/<?= (int)$m['id'] ?>/result" class="inline-form" data-reason="<?= e(t('result.dispute_reason')) ?>" data-confirm="<?= e(t('result.dispute')) ?>"><?= csrf_field() ?><input type="hidden" name="decision" value="dispute"><button class="btn btn-danger" type="submit"><?= icon('alert') ?><span><?= e(t('result.dispute')) ?></span></button></form>
      </div>
      <?php endif; ?>
    <?php else: ?><p class="muted"><?= e(t('result.not_ready')) ?></p><?php endif; ?>
    <h2><?= e(t('protest.title')) ?></h2>
    <?php if ($protest): ?><p><?= status_badge($protest['status']) ?> <?= e((string)$protest['decision_note']) ?></p>
    <?php elseif ($protestOpen): ?>
      <p class="small muted"><?= e(t('protest.help', ['fee' => money_rm($rules['protest_fee_sen']), 'min' => $rules['protest_deadline_minutes']])) ?></p>
      <form method="post" action="/captain/matches/<?= (int)$m['id'] ?>/protest" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= e($idem) ?>">
        <?= Ui::field('reason', t('protest.reason'), 'textarea', ['required' => true, 'maxlength' => 2000, 'rows' => 3]) ?>
        <?= Ui::field('method', t('pay.method'), 'select', ['required' => true, 'options' => ['bank' => t('pay.bank'), 'qr' => t('pay.qr')], 'no_blank' => true]) ?>
        <?= Ui::field('reference', t('pay.reference'), 'text', ['maxlength' => 80]) ?>
        <?= Ui::field('fee_evidence[]', t('protest.fee_evidence'), 'file', ['required' => true, 'multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png']) ?>
        <?= Ui::field('evidence[]', t('protest.evidence'), 'file', ['multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png']) ?>
        <?= Ui::field('video', t('protest.video'), 'file', ['accept' => 'video/mp4,video/quicktime,video/webm', 'help' => t('protest.video_help')]) ?>
        <button class="btn btn-danger" type="submit"><?= e(t('protest.submit')) ?></button>
      </form>
    <?php else: ?><p class="muted small"><?= e(t('protest.closed')) ?></p><?php endif; ?>
  </section>
</div>
