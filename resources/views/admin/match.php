<?php use App\Helpers\Ui; $id = (int)$m['id']; $act = fn(string $a, string $l, string $v = 'secondary', array $o = []) => Ui::action('/admin/matches/' . $id . '/action', $l, $v, $o + ['fields' => ['action' => $a]]); $pre = in_array($m['status'], ['scheduled', 'preparation', 'awaiting_lineup', 'ready'], true); ?>
<?= Ui::pageHead($snap['home']['name'] . ' v ' . $snap['away']['name'], '#' . $m['match_no'] . ' · ' . t('stage.' . $m['stage']) . ' · ' . kl($m['scheduled_at']), '<a class="btn btn-secondary" href="/marshal/match/' . $id . '">' . icon('whistle') . '<span>' . e(t('nav.match_console')) . '</span></a> <a class="btn btn-ghost" href="/marshal/match/' . $id . '/report.pdf">' . icon('download') . '<span>' . e(t('console.report')) . '</span></a>') ?>
<div class="scoreline"><span><?= e($snap['home']['name']) ?></span><b><?= (int)$m['home_score'] ?> – <?= (int)$m['away_score'] ?></b><span><?= e($snap['away']['name']) ?></span><?= status_badge($m['status']) ?></div>
<?php if ($m['interruption_reason']): ?><p class="note"><?= icon('alert') ?><?= e(t('match.interruption')) ?>: <?= e($m['interruption_reason']) ?></p><?php endif; ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('admin.match_actions')) ?></h2>
    <div class="actions wrap-actions">
      <?php if ($m['status'] === 'disputed' || $m['status'] === 'abandoned'): ?><?= $act('finalize', t('admin.finalize_admin'), 'primary', ['reason' => true, 'confirm' => t('admin.finalize_admin')]) ?><?= $m['status'] === 'disputed' ? $act('return_to_awaiting', t('admin.return_awaiting'), 'ghost', ['reason' => true]) : '' ?><?php endif; ?>
      <?php if ($m['status'] === 'awaiting_result'): ?><?= $act('exception_confirm', t('admin.exception_home'), 'ghost', ['fields' => ['action' => 'exception_confirm', 'side' => 'home'], 'reason' => true]) ?><?= $act('exception_confirm', t('admin.exception_away'), 'ghost', ['fields' => ['action' => 'exception_confirm', 'side' => 'away'], 'reason' => true]) ?><?php endif; ?>
      <?php if (in_array($m['status'], ['finalized', 'walkover'], true)): ?><?= $act('reopen', t('admin.reopen'), 'danger', ['reason' => true, 'confirm' => t('admin.reopen_confirm')]) ?><?php endif; ?>
      <?php if ($m['status'] === 'interrupted'): ?><?= $act('abandon', t('admin.abandon'), 'danger', ['reason' => true, 'confirm' => t('admin.abandon')]) ?><?php endif; ?>
      <?php if ($pre): ?><?= $act('postponed', t('status.postponed'), 'ghost', ['reason' => true]) ?><?= $act('cancelled', t('status.cancelled'), 'ghost', ['reason' => true, 'confirm' => t('status.cancelled')]) ?><?php endif; ?>
      <?php if ($m['status'] === 'postponed'): ?><?= $act('scheduled', t('status.scheduled'), 'ghost', ['reason' => true]) ?><?php endif; ?>
      <?= $act('publish', (int)$m['is_published'] ? t('admin.unpublish') : t('admin.publish'), 'ghost') ?>
    </div>
    <?php if ($pre && $m['home_team_id'] && $m['away_team_id']): ?>
      <h3><?= e(t('admin.walkover')) ?></h3>
      <form method="post" action="/admin/matches/<?= $id ?>/action" class="form grid-3" data-confirm="<?= e(t('admin.walkover_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="walkover">
        <?= Ui::field('absent', t('admin.absent_team'), 'select', ['required' => true, 'options' => ['home' => $snap['home']['name'], 'away' => $snap['away']['name']] + ($m['stage'] === 'group' ? ['both' => t('admin.both_absent')] : []), 'no_blank' => true]) ?>
        <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
        <button class="btn btn-danger" type="submit"><?= e(t('admin.walkover')) ?></button>
      </form>
    <?php endif; ?>
    <?php if (in_array($m['status'], ['interrupted', 'abandoned', 'disputed', 'awaiting_result'], true)): ?>
      <h3><?= e(t('admin.decision')) ?></h3>
      <form method="post" action="/admin/matches/<?= $id ?>/action" class="form grid-4" data-confirm="<?= e(t('admin.decision_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="decision">
        <?= Ui::field('home_score', $snap['home']['name'], 'number', ['required' => true, 'min' => 0, 'max' => 99, 'value' => (string)$m['home_score']]) ?>
        <?= Ui::field('away_score', $snap['away']['name'], 'number', ['required' => true, 'min' => 0, 'max' => 99, 'value' => (string)$m['away_score']]) ?>
        <?= Ui::field('winner', t('admin.winner_override'), 'select', ['options' => ['home' => $snap['home']['name'], 'away' => $snap['away']['name']], 'blank' => t('admin.by_score')]) ?>
        <?= Ui::field('reason', t('admin.referee_report'), 'text', ['required' => true, 'maxlength' => 255]) ?>
        <button class="btn btn-primary" type="submit"><?= e(t('admin.apply_decision')) ?></button>
      </form>
    <?php endif; ?>
    <?php if ($m['stage'] !== 'group' && $pre): ?>
      <h3><?= e(t('admin.pairing')) ?></h3>
      <form method="post" action="/admin/matches/<?= $id ?>/action" class="form grid-3"><?= csrf_field() ?><input type="hidden" name="action" value="pairing">
        <?= Ui::field('home_source', t('bracket.home_source'), 'text', ['required' => true, 'value' => (string)$m['home_source'], 'maxlength' => 10]) ?>
        <?= Ui::field('away_source', t('bracket.away_source'), 'text', ['required' => true, 'value' => (string)$m['away_source'], 'maxlength' => 10]) ?>
        <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
        <button class="btn btn-secondary" type="submit"><?= e(t('ui.save')) ?></button>
      </form>
    <?php endif; ?>
    <h3><?= e(t('role.marshal')) ?></h3>
    <ul class="tag-list"><?php foreach ($marshals as $mm): ?><li><?= e($mm['display_name']) ?> <?= Ui::action('/admin/matches/' . $id . '/marshal', '×', 'ghost', ['size' => 'btn-sm', 'fields' => ['user_id' => $mm['id'], 'remove' => 1]]) ?></li><?php endforeach; ?></ul>
  </section>
  <section class="card">
    <h2><?= e(t('result.confirmations')) ?></h2>
    <?= Ui::table(['team' => t('ui.team'), 'result_version' => 'v', 'decision' => t('ui.decision'), 'who' => t('ui.by')], $conf, fn($r, $k) => match ($k) { 'decision' => status_badge($r['decision'] === 'confirm' ? 'confirmed' : 'disputed') . ($r['reason'] ? '<small class="d-block muted">' . e($r['reason']) . '</small>' : ''), 'who' => e($r['display_name']) . ((int)$r['via_admin_exception'] ? ' <span class="badge badge-warn">' . e(t('admin.exception')) . '</span>' : ''), default => null }, t('result.none')) ?>
    <?php if ($protests): ?><h3><?= e(t('protest.title')) ?></h3><?= Ui::table(['team' => t('ui.team'), 'reason' => t('ui.reason'), 'status' => t('ui.status')], $protests, fn($r, $k) => $k === 'status' ? status_badge($r['status']) : ($k === 'reason' ? e(mb_strimwidth($r['reason'], 0, 120, '…')) : null)) ?><a href="/admin/discipline"><?= e(t('nav.discipline')) ?> ›</a><?php endif; ?>
    <h3><?= e(t('match.timeline')) ?></h3>
    <?= Ui::table(['seq' => '#', 'minute_display' => "'", 'etype' => t('ui.event'), 'full_name' => t('ui.player'), 'status' => t('ui.status')], $events, fn($r, $k) => match ($k) { 'etype' => e(t('event.' . $r['etype'])), 'status' => $r['status'] === 'active' ? '' : '<span class="badge badge-muted">' . e(t('status.voided')) . '</span><small class="d-block muted">' . e((string)$r['void_reason']) . '</small>', default => null }, t('match.no_events')) ?>
  </section>
</div>
