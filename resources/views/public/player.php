<?php use App\Helpers\Ui; ?>
<section class="card player-hero">
  <?php if ($reg['public_photo_path']): ?><img class="player-photo" src="<?= e($reg['public_photo_path']) ?>" alt="" width="120" height="120"><?php else: ?><span class="player-photo placeholder"><?= icon('user') ?></span><?php endif; ?>
  <div>
    <p class="eyebrow"><?= e($reg['team_name']) ?> · <?= (int)$reg['year'] ?></p>
    <h1><?= e($identity['full_name']) ?></h1>
    <p class="chips"><span class="chip"><?= e(t('class.' . $reg['classification'])) ?></span><span class="chip">#<?= (int)$reg['jersey_home'] ?> / #<?= (int)$reg['jersey_away'] ?></span><?php if ($reg['position_primary']): ?><span class="chip"><?= e($reg['position_primary']) ?></span><?php endif; ?></p>
  </div>
</section>
<section class="card">
  <h2><?= e(t('player.career')) ?></h2>
  <?= Ui::table(['year' => t('ui.edition'), 'team_name' => t('ui.team'), 'apps' => t('st.apps'), 'starts' => t('st.starts'), 'goals' => t('st.goals'), 'assists' => t('st.assists'), 'yellow' => t('st.yellow'), 'red' => t('st.red'), 'minutes' => t('st.minutes')], $career, fn($r, $k) => $k === 'minutes' ? e($r['minutes'] . ($r['minutes_complete'] ? '' : '*')) : null, t('player.no_stats')) ?>
</section>
