<?php use App\Helpers\Ui; $cid = (int)($cat['id'] ?? 0); ?>
<?= Ui::pageHead(t('nav.awards'), null, $cat ? Ui::action('/admin/awards?cat=' . $cid, t('award.compute'), 'gold', ['fields' => ['action' => 'compute'], 'icon' => 'trophy']) : '') ?>
<nav class="tabs"><?php foreach ($cats as $c): ?><a href="?cat=<?= (int)$c['id'] ?>"<?= (int)$c['id'] === $cid ? ' class="active"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?></nav>
<section class="card">
  <?= Ui::table(['atype' => t('ui.award'), 'winner' => t('ui.winner'), 'value_text' => t('ui.value'), 'note' => t('ui.note'), 'status' => t('ui.status'), 'act' => ''], $awards, fn($r, $k) => match ($k) {
      'atype' => e(t('award.' . $r['atype'])) . ($r['division'] ? ' · ' . e(strtoupper($r['division'])) : ''),
      'winner' => e((string)($r['team_name'] ?? $r['player_name'] ?? '—')) . ($r['player_team'] ? '<small class="d-block muted">' . e($r['player_team']) . '</small>' : ''),
      'status' => status_badge($r['status']),
      'act' => Ui::action('/admin/awards?cat=' . (int)$r['category_id'], $r['status'] === 'published' ? t('award.unpublish') : t('award.publish'), $r['status'] === 'published' ? 'ghost' : 'primary', ['size' => 'btn-sm', 'fields' => ['action' => $r['status'] === 'published' ? 'unpublish' : 'publish', 'award_id' => $r['id']]]),
      default => null,
  }, t('award.none_yet')) ?>
</section>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('award.decide')) ?></h2>
    <p class="small muted"><?= e(t('award.decide_help')) ?></p>
    <form method="post" action="/admin/awards?cat=<?= $cid ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="decide">
      <?= Ui::field('atype', t('ui.award'), 'select', ['required' => true, 'options' => ['golden_glove' => t('award.golden_glove'), 'mvp' => t('award.mvp'), 'golden_boot' => t('award.golden_boot'), 'fair_play' => t('award.fair_play'), 'champion' => t('award.champion'), 'runner_up' => t('award.runner_up'), 'third_place' => t('award.third_place')]]) ?>
      <?= Ui::field('division', t('award.division'), 'select', ['options' => ['legend' => 'LEGEND', 'master' => 'MASTER', 'amateur' => 'AMATEUR'], 'blank' => t('award.individual')]) ?>
      <?= Ui::field('registration_id', t('ui.player'), 'select', ['options' => array_column(array_map(fn($p) => ['id' => $p['id'], 'l' => $p['team'] . ' #' . $p['jersey_home'] . ' ' . $p['full_name']], $players), 'l', 'id')]) ?>
      <?= Ui::field('team_id', t('ui.team'), 'select', ['options' => array_column($teams, 'name', 'id')]) ?>
      <?= Ui::field('reason', t('award.basis'), 'text', ['required' => true, 'maxlength' => 255]) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
  </section>
  <section class="card">
    <h2><?= e(t('award.records')) ?></h2>
    <h3><?= e(t('award.golden_boot')) ?></h3>
    <?= Ui::table(['full_name' => t('ui.player'), 'team_name' => t('ui.team'), 'goals' => t('st.goals')], $scorers, null, t('scorers.none')) ?>
    <h3><?= e(t('award.golden_glove')) ?></h3>
    <?= Ui::table(['name' => t('ui.player'), 'team' => t('ui.team'), 'starts' => t('award.gk_starts'), 'team_conceded' => t('award.gk_conceded')], $gk, null, t('award.no_gk')) ?>
    <h3><?= e(t('award.fair_play')) ?></h3>
    <?= Ui::table(['team' => t('ui.team'), 'matches' => t('st.played'), 'points' => t('award.fp_points')], $fair, null, '—') ?>
    <p class="small muted"><?= e(t('award.fp_formula')) ?></p>
  </section>
</div>
