<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.dashboard'), $ed['name'] ?? t('edition.none_active')) ?>
<?php if (!$ed): ?><div class="card attention"><?= icon('alert') ?> <?= e(t('edition.none_active')) ?> <a href="/admin/editions"><?= e(t('nav.editions')) ?> ›</a></div><?php endif; ?>
<h2 class="section-title"><?= e(t('admin.queues')) ?></h2>
<div class="kpi-row">
  <?= Ui::kpi(t('admin.q_captains'), $k['captains'], 'user', '/admin/captains', $k['captains'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_teams'), $k['teams'], 'shield', '/admin/teams?status=submitted', $k['teams'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_payments'), $k['payments'], 'wallet', '/admin/payments', $k['payments'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_players'), $k['players'], 'users', '/admin/players?status=submitted', $k['players'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_squads'), $k['squads'], 'check', '/admin/teams?squad=captain_confirmed', $k['squads'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_amend'), $k['amend'], 'edit', '/admin/amendments', $k['amend'] ? 'warn' : '') ?>
  <?= Ui::kpi(t('admin.q_disputes'), $k['disputes'], 'alert', '/admin/matches?status=attention', $k['disputes'] ? 'bad' : '') ?>
  <?= Ui::kpi(t('admin.q_cases'), $k['cases'], 'card', '/admin/discipline', $k['cases'] ? 'warn' : '') ?>
</div>
<h2 class="section-title"><?= e(t('admin.overview')) ?></h2>
<div class="kpi-row">
  <?= Ui::kpi(t('admin.approved_teams'), $k['approved_teams'], 'shield') ?>
  <?= Ui::kpi(t('admin.approved_players'), $k['approved_players'], 'users') ?>
  <?= Ui::kpi(t('checkin.today'), $k['checked'], 'qr', '/marshal/checkin') ?>
  <?= Ui::kpi(t('admin.live'), $k['live'], 'live', '/admin/matches?status=live', $k['live'] ? 'live' : '') ?>
  <?= Ui::kpi(t('admin.privacy_open'), $k['privacy'], 'lock', '/admin/privacy') ?>
  <?= Ui::kpi(t('admin.system_alerts'), $k['failed_jobs'], 'settings', '/admin/system/jobs', $k['failed_jobs'] ? 'bad' : '') ?>
</div>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('reg.slots')) ?></h2>
    <?php foreach ($slots as $s): ?><div class="slot-row"><b><?= e($s['cat']['name']) ?></b><?= Ui::progress($s['s']['approved'], $s['s']['max'], $s['s']['approved'] . '/' . $s['s']['max'] . ' · ' . t('admin.pending_n', ['n' => $s['s']['pending']]) . ' · ' . t('admin.waitlist_n', ['n' => $s['s']['waitlisted']])) ?></div><?php endforeach; ?>
    <?php if ($k['sync_pending']): ?><p class="small muted"><?= icon('clock') ?><?= e(t('admin.sync_pending', ['n' => $k['sync_pending']])) ?></p><?php endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('admin.attention_matches')) ?></h2>
    <?php if (!$live): echo Ui::empty(t('admin.no_live'), 'ball'); endif; ?>
    <div class="card-stack"><?php foreach ($live as $m): ?><a class="console-item" href="/admin/matches/<?= (int)$m['id'] ?>"><span class="ci-teams"><b><?= e((string)$m['home_name']) ?></b><b><?= e((string)$m['away_name']) ?></b></span><span class="ci-score"><?= (int)$m['home_score'] ?>–<?= (int)$m['away_score'] ?></span><span class="ci-status"><?= status_badge($m['status']) ?></span></a><?php endforeach; ?></div>
  </section>
</div>
