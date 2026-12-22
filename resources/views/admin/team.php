<?php use App\Helpers\Ui; $id = (int)$team['id']; $act = fn(string $a, string $label, string $v = 'secondary', array $o = []) => Ui::action('/admin/teams/' . $id . '/action', $label, $v, $o + ['fields' => ['action' => $a]]); ?>
<?= Ui::pageHead($team['name'], $cat['name'] . ' · ' . $school, '<a class="btn btn-ghost" href="/admin/players?team=' . $id . '">' . icon('users') . '<span>' . e(t('nav.players')) . '</span></a>') ?>
<div class="actions wrap-actions">
  <?php if (in_array($team['status'], ['submitted', 'waitlisted'], true)): ?>
    <?= $act('approve', t('team.approve'), 'primary', ['confirm' => t('team.approve_confirm')]) ?><?= $act('reject', t('ui.reject'), 'danger', ['reason' => true, 'confirm' => t('ui.reject')]) ?>
  <?php endif; ?>
  <?php if ($team['squad_status'] === 'captain_confirmed'): ?><?= $act('approve_squad', t('squad.approve_lock'), 'gold', ['confirm' => t('squad.approve_lock_confirm')]) ?><?= $act('return_squad', t('squad.return'), 'ghost', ['reason' => true]) ?><?php endif; ?>
  <?php if (in_array($team['status'], ['submitted', 'approved', 'waitlisted'], true)): ?>
    <?= $act('withdrawn', t('team.withdraw'), 'ghost', ['reason' => true, 'confirm' => t('team.forfeit_warning')]) ?><?= $act('cancelled', t('team.cancel'), 'ghost', ['reason' => true, 'confirm' => t('team.forfeit_warning')]) ?><?= $act('disqualified', t('team.disqualify'), 'danger', ['reason' => true, 'confirm' => t('team.disqualify')]) ?>
  <?php endif; ?>
  <a class="btn btn-secondary" href="/admin/teams/<?= $id ?>/players/new"><?= icon('plus') ?><span><?= e(t('player.add')) ?></span></a>
</div>
<div class="kpi-row compact">
  <?= Ui::kpi(t('team.status'), t('status.' . $team['status']), 'shield') ?>
  <?= Ui::kpi(t('squad.status'), t('status.' . $team['squad_status']), 'users') ?>
  <?= Ui::kpi(t('pay.paid'), money_rm($pay['paid_fees']) . ' / ' . money_rm($pay['fee']), 'wallet', null, $pay['fully_paid'] ? 'ok' : 'warn') ?>
  <?= Ui::kpi(t('pay.fines'), money_rm($pay['fines_outstanding']), 'card') ?>
</div>
<?php if ($issues): ?><div class="card attention"><ul class="issues"><?php foreach ($issues as $i): ?><li><?= icon('alert') ?><?= e(t($i)) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="card">
  <h2><?= e(t('nav.squad')) ?></h2>
  <?= Ui::table(['j' => '#', 'name' => t('ui.name'), 'class' => t('player.type'), 'status' => t('ui.status'), 'elig' => t('player.eligibility'), 'act' => ''], $roster, fn($r, $k) => match ($k) {
      'j' => (int)$r['jersey_home'] . '/' . (int)$r['jersey_away'],
      'name' => e($r['full_name']) . ($r['designation'] === 'captain' ? ' <abbr title="Captain">C</abbr>' : ''),
      'class' => e(t('class.' . $r['classification'])),
      'status' => status_badge($r['status']),
      'elig' => status_badge($r['eligibility_status']),
      'act' => '<a class="btn btn-sm btn-secondary" href="/admin/players/' . (int)$r['id'] . '">' . e(t('ui.review')) . '</a>',
      default => null,
  }, t('squad.empty')) ?>
</section>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('team.details')) ?></h2>
    <div class="team-hero"><?= Ui::teamBadge($team['name'], $team['logo_path'], 'xl') ?></div>
    <?= Ui::dl([t('team.captain') => e($captain['display_name'] ?? '—'), t('team.submitted') => e(kl($team['submitted_at'])), t('team.via') => e($team['created_via']), t('pay.fee_snapshot') => e(money_rm($team['fee_snapshot_sen']) . ' / ' . money_rm($team['deposit_snapshot_sen'])), t('pay.deadline_label') => e(kl($team['balance_deadline']))]) ?>
    <details><summary class="btn btn-sm btn-ghost"><?= icon('edit') ?><?= e(t('ui.edit')) ?></summary>
      <form method="post" action="/admin/teams/<?= $id ?>/action" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="update">
        <?= Ui::field('name', t('team.name'), 'text', ['required' => true, 'value' => $team['name'], 'maxlength' => 80]) ?>
        <div class="grid-2"><?= Ui::field('home_colour', t('team.home_colour'), 'text', ['required' => true, 'value' => $team['home_colour']]) ?><?= Ui::field('away_colour', t('team.away_colour'), 'text', ['required' => true, 'value' => $team['away_colour']]) ?></div>
        <?= Ui::field('manager_name', t('team.manager_name'), 'text', ['required' => true, 'value' => $team['manager_name']]) ?>
        <?= Ui::field('balance_deadline', t('pay.deadline_label'), 'datetime-local', ['value' => kl_input($team['balance_deadline'])]) ?>
        <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
        <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
      </form>
      <form method="post" action="/admin/teams/<?= $id ?>/action" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="logo">
        <?= Ui::field('logo', t('team.logo'), 'file', ['required' => true, 'accept' => 'image/png,image/jpeg']) ?><?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
        <button class="btn btn-secondary" type="submit"><?= e(t('team.change_logo')) ?></button>
      </form>
    </details>
    <h3><?= e(t('team.reopen')) ?></h3>
    <form method="post" action="/admin/teams/<?= $id ?>/action" class="form grid-3"><?= csrf_field() ?><input type="hidden" name="action" value="reopen">
      <?= Ui::field('wtype', t('ui.window'), 'select', ['required' => true, 'options' => ['player' => t('window.player'), 'amendment' => t('window.amendment'), 'final_squad' => t('window.final_squad'), 'team' => t('window.team')], 'no_blank' => true]) ?>
      <?= Ui::field('until', t('ui.until'), 'datetime-local', ['required' => true]) ?>
      <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('team.reopen')) ?></button>
    </form>
    <?php if ($overrides): ?><?= Ui::table(['wtype' => t('ui.window'), 'open_until' => t('ui.until'), 'reason' => t('ui.reason')], $overrides, fn($r, $k) => $k === 'open_until' ? e(kl($r['open_until'])) : ($k === 'wtype' ? e(t('window.' . $r['wtype'])) : null)) ?><?php endif; ?>
    <?php if ($ccr): ?><h3><?= e(t('team.captain_change')) ?></h3>
    <?= Ui::table(['display_name' => t('team.new_captain'), 'reason' => t('ui.reason'), 'status' => t('ui.status'), 'act' => ''], $ccr, fn($r, $k) => match ($k) { 'status' => status_badge($r['status']), 'act' => $r['status'] === 'pending' ? Ui::action('/admin/teams/' . (int)$r['team_id'] . '/action', t('ui.approve'), 'primary', ['size' => 'btn-sm', 'fields' => ['action' => 'captain_change', 'request_id' => $r['id'], 'decision' => 'approve'], 'reason' => true]) . Ui::action('/admin/teams/' . (int)$r['team_id'] . '/action', t('ui.reject'), 'ghost', ['size' => 'btn-sm', 'fields' => ['action' => 'captain_change', 'request_id' => $r['id'], 'decision' => 'reject'], 'reason' => true]) : '', default => null }) ?>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('pay.title')) ?></h2>
    <?= Ui::table(['submitted_at' => t('ui.date'), 'kind' => t('pay.kind'), 'amount_sen' => t('pay.amount'), 'status' => t('ui.status')], $subs, fn($r, $k) => match ($k) { 'submitted_at' => e(kl($r['submitted_at'], 'd M Y')), 'kind' => e(t('pay.kind_' . $r['kind'])), 'amount_sen' => e(money_rm($r['amount_sen'])), 'status' => status_badge($r['status']) . ($r['receipt_no'] ? ' <a href="/admin/payments/' . (int)$r['id'] . '/receipt">' . e($r['receipt_no']) . '</a>' : ''), default => null }, t('pay.none')) ?>
    <h3><?= e(t('pay.fines')) ?></h3>
    <?= Ui::table(['reason' => t('ui.reason'), 'amount_sen' => t('pay.amount'), 'status' => t('ui.status'), 'act' => ''], $fines, fn($r, $k) => match ($k) { 'amount_sen' => e(money_rm($r['amount_sen'])), 'status' => status_badge($r['status']), 'act' => $r['status'] === 'outstanding' ? Ui::action('/admin/fines/' . (int)$r['id'] . '/waive', t('pay.waive'), 'ghost', ['size' => 'btn-sm', 'reason' => true]) : '', default => null }, t('pay.no_fines')) ?>
    <form method="post" action="/admin/teams/<?= $id ?>/action" class="form grid-3"><?= csrf_field() ?><input type="hidden" name="action" value="fine">
      <?= Ui::field('amount', t('pay.amount_rm'), 'text', ['required' => true, 'inputmode' => 'decimal']) ?><?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('pay.add_fine')) ?></button>
    </form>
  </section>
</div>
