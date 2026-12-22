<?php use App\Helpers\Ui; use App\Core\View; ?>
<?= Ui::pageHead(t('nav.standings'), $provisional ? t('standings.provisional_note') : t('standings.official_note'), '<a class="btn btn-ghost btn-sm" href="?cat=' . e($cat['code'] ?? '') . ($provisional ? '' : '&view=live') . '">' . e($provisional ? t('standings.show_official') : t('standings.show_live')) . '</a>') ?>
<?= View::partial('partials/cat_tabs', ['cats' => $cats, 'cat' => $cat]) ?>
<?php if (!$groups): echo Ui::empty(t('standings.none'), 'list'); endif; ?>
<div class="group-grid">
<?php foreach ($groups as $g): $st = $provisional ? $g['live'] : $g['official']; ?>
  <section class="card standings">
    <h2><?= e(t('ui.group')) ?> <?= e($st['group']['code']) ?><?= $st['complete'] ? ' <span class="badge badge-ok">' . e(t('standings.complete')) . '</span>' : '' ?></h2>
    <div class="table-wrap"><table class="table compact">
      <thead><tr><th>#</th><th><?= e(t('ui.team')) ?></th><th title="<?= e(t('st.played')) ?>">P</th><th title="<?= e(t('st.won')) ?>">W</th><th title="<?= e(t('st.drawn')) ?>">D</th><th title="<?= e(t('st.lost')) ?>">L</th><th title="<?= e(t('st.gf')) ?>">GF</th><th title="<?= e(t('st.ga')) ?>">GA</th><th title="<?= e(t('st.gd')) ?>">GD</th><th title="<?= e(t('st.pts')) ?>">Pts</th></tr></thead>
      <tbody><?php foreach ($st['rows'] as $r): ?>
        <tr class="pos-<?= (int)$r['pos'] ?>"><td><?= (int)$r['pos'] ?></td><td><?= Ui::teamBadge($r['team']['name'], $r['team']['logo_path'], 'sm') ?><?= $r['tied'] ? ' <span class="badge badge-warn" title="' . e(t('standings.lots_pending')) . '">=</span>' : '' ?><?= $r['ded'] ? ' <small class="muted">(-' . (int)$r['ded'] . ')</small>' : '' ?></td><td><?= $r['p'] ?></td><td><?= $r['w'] ?></td><td><?= $r['d'] ?></td><td><?= $r['l'] ?></td><td><?= $r['gf'] ?></td><td><?= $r['ga'] ?></td><td><?= $r['gd'] > 0 ? '+' : '' ?><?= $r['gd'] ?></td><td><b><?= $r['pts'] ?></b></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>
<?php endforeach; ?>
</div>
<p class="legend muted"><?= e(t('standings.legend')) ?></p>
