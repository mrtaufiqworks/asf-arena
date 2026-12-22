<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead($team['name'], $school, '<a class="btn btn-secondary" href="/captain/team-sheet.pdf">' . icon('download') . '<span>' . e(t('report.team_sheet')) . '</span></a>') ?>
<div class="two-col">
  <section class="card">
    <div class="team-hero"><?= Ui::teamBadge($team['name'], $team['logo_path'], 'xl') ?></div>
    <?= Ui::dl([t('team.status') => status_badge($team['status']), t('squad.status') => status_badge($team['squad_status']), t('team.home_colour') => e($team['home_colour']), t('team.away_colour') => e($team['away_colour']), t('team.manager_name') => e($team['manager_name']), t('team.manager_phone') => e($phone ? mask_phone($phone) : '—'), t('team.submitted') => e(kl($team['submitted_at']))]) ?>
    <?php if ($team['status_reason']): ?><p class="note"><?= e($team['status_reason']) ?></p><?php endif; ?>
    <p class="small muted"><?= icon('lock') ?><?= e(t('team.name_locked_help')) ?></p>
  </section>
  <section class="card">
    <h2><?= e(t('team.update')) ?></h2>
    <form method="post" action="/captain/team" class="form"><?= csrf_field() ?>
      <?= Ui::field('manager_name', t('team.manager_name'), 'text', ['required' => true, 'maxlength' => 150, 'value' => $team['manager_name'], 'data-format' => 'upper']) ?>
      <?= Ui::field('manager_phone', t('team.manager_phone'), 'tel', ['required' => true, 'maxlength' => 16, 'value' => (string)$phone, 'data-format' => 'phone']) ?>
      <?= Ui::field('home_colour', t('team.home_colour'), 'text', ['required' => true, 'maxlength' => 40, 'value' => $team['home_colour']]) ?>
      <?= Ui::field('away_colour', t('team.away_colour'), 'text', ['required' => true, 'maxlength' => 40, 'value' => $team['away_colour']]) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
    <h2><?= e(t('team.captain_change')) ?></h2>
    <form method="post" action="/captain/captain-change" class="form"><?= csrf_field() ?>
      <?= Ui::field('new_email', t('team.new_captain_email'), 'email', ['required' => true, 'maxlength' => 190, 'help' => t('team.captain_change_help')]) ?>
      <?= Ui::field('reason', t('ui.reason'), 'textarea', ['required' => true, 'maxlength' => 255, 'rows' => 2]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('ui.submit')) ?></button>
    </form>
    <?php if ($requests): ?><?= Ui::table(['created_at' => t('ui.date'), 'status' => t('ui.status')], $requests, fn($r, $k) => $k === 'status' ? status_badge($r['status']) : e(kl($r['created_at']))) ?><?php endif; ?>
  </section>
</div>
