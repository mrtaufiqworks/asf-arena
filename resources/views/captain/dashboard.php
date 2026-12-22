<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('captain.hello', ['name' => mb_convert_case($u['display_name'], MB_CASE_TITLE)]), $ed['name'] ?? null) ?>
<?php if (!$team): ?>
  <section class="card cta">
    <h2><?= e(t('captain.no_team')) ?></h2>
    <?php if (!empty($slots)): ?><div class="slot-list"><?php foreach ($slots as $s): ?><div class="slot-row"><b><?= e($s['cat']['name']) ?></b><?= Ui::progress($s['s']['approved'], $s['s']['max'], t('reg.remaining', ['n' => $s['s']['remaining']])) ?></div><?php endforeach; ?></div><?php endif; ?>
    <?php if (!empty($team_window_open)): ?><a class="btn btn-primary" href="/captain/team/register"><?= icon('plus') ?><span><?= e(t('team.register')) ?></span></a><?php else: ?><p class="muted"><?= e(t('window.closed_team')) ?></p><?php endif; ?>
  </section>
<?php else: ?>
  <div class="kpi-row">
    <?= Ui::kpi(t('team.status'), t('status.' . $team['status']), 'shield', '/captain/team', $team['status'] === 'approved' ? 'ok' : 'warn') ?>
    <?= Ui::kpi(t('pay.outstanding'), money_rm($pay['outstanding'] + $pay['fines_outstanding']), 'wallet', '/captain/payments', ($pay['outstanding'] + $pay['fines_outstanding']) > 0 ? 'warn' : 'ok') ?>
    <?= Ui::kpi(t('squad.approved'), $roster_counts['approved'] . ' / ' . $rules['squad_max'], 'users', '/captain/squad', $roster_counts['approved'] >= $rules['squad_min'] ? 'ok' : '') ?>
    <?= Ui::kpi(t('squad.imports'), $roster_counts['imports'] . ' / ' . $rules['import_max'], 'globe', '/captain/squad') ?>
    <?= Ui::kpi(t('checkin.today'), $checked . ' / ' . $roster_counts['approved'], 'qr', '/captain/attendance') ?>
  </div>

  <?php if ($lineups || $results): ?>
  <section class="card attention">
    <h2><?= icon('alert') ?><?= e(t('captain.action_needed')) ?></h2>
    <ul class="action-list">
      <?php foreach ($lineups as $l): ?><li><a href="/captain/matches/<?= (int)$l['match_id'] ?>"><?= e(t('captain.confirm_lineup', ['no' => $l['match_no']])) ?></a></li><?php endforeach; ?>
      <?php foreach ($results as $m): ?><li><a href="/captain/matches/<?= (int)$m['id'] ?>"><?= e(t('captain.confirm_result', ['no' => $m['match_no']])) ?></a></li><?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <div class="two-col">
    <section class="card">
      <h2><?= e(t('captain.progress')) ?></h2>
      <ol class="progress-steps">
        <li class="<?= $team['status'] === 'approved' ? 'done' : 'current' ?>"><?= e(t('captain.step_team')) ?></li>
        <li class="<?= $pay['deposit_verified'] ? 'done' : '' ?>"><?= e(t('captain.step_deposit')) ?></li>
        <li class="<?= $roster_counts['approved'] >= $rules['squad_min'] ? 'done' : ($pay['deposit_verified'] ? 'current' : '') ?>"><?= e(t('captain.step_players')) ?></li>
        <li class="<?= in_array($team['squad_status'], ['locked', 'approved'], true) ? 'done' : ($team['squad_status'] === 'captain_confirmed' ? 'current' : '') ?>"><?= e(t('captain.step_squad')) ?></li>
        <li class="<?= $pay['fully_paid'] ? 'done' : '' ?>"><?= e(t('captain.step_full_payment')) ?></li>
      </ol>
      <?php if ($issues): ?><h3><?= e(t('squad.issues')) ?></h3><ul class="issues"><?php foreach ($issues as $i): ?><li><?= icon('alert') ?><?= e(t($i)) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <h3><?= e(t('captain.windows')) ?></h3>
      <ul class="window-list"><?php foreach ($windows as $w => $info): ?><li><span><?= e(t('window.' . $w)) ?></span><?= $info['open'] ? status_badge('open') : '<span class="badge badge-muted">' . e(t('ui.closed')) . '</span>' ?><small class="muted"><?= $info['row'] ? e(kl($info['row']['ends_at'], 'd M H:i')) : '' ?></small></li><?php endforeach; ?></ul>
    </section>
    <section class="card">
      <h2><?= e(t('captain.upcoming')) ?></h2>
      <?php if (!$upcoming): echo Ui::empty(t('home.no_upcoming'), 'calendar'); endif; ?>
      <div class="card-stack"><?php foreach ($upcoming as $m) { echo Ui::matchCard($m); } ?></div>
    </section>
  </div>
<?php endif; ?>
