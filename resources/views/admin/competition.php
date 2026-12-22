<?php use App\Helpers\Ui; $cid = (int)($cat['id'] ?? 0); $act = fn(string $a, string $l, string $v = 'secondary', array $o = []) => Ui::action('/admin/competition?cat=' . $cid, $l, $v, $o + ['fields' => ['action' => $a]]); ?>
<?= Ui::pageHead(t('nav.competition')) ?>
<nav class="tabs"><?php foreach ($cats as $c): ?><a href="?cat=<?= (int)$c['id'] ?>"<?= (int)$c['id'] === $cid ? ' class="active"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?></nav>
<?php if (!$cat): echo Ui::empty(t('cat.none')); return; endif; ?>
<div class="actions wrap-actions">
  <?= $act('auto_draw', t('comp.auto_draw'), 'secondary', ['confirm' => t('comp.auto_draw_confirm'), 'icon' => 'shuffle']) ?>
  <?= $act('fixtures', t('comp.generate_fixtures'), 'secondary', ['confirm' => t('comp.fixtures_confirm'), 'icon' => 'calendar']) ?>
  <?= $act('knockout', t('comp.generate_knockout'), 'secondary', ['confirm' => t('comp.knockout_confirm'), 'icon' => 'bracket']) ?>
  <?= $act('resolve', t('comp.resolve_bracket'), 'ghost', ['icon' => 'check']) ?>
  <a class="btn btn-ghost" href="/admin/matches?cat=<?= $cid ?>"><?= icon('calendar') ?><span><?= e(t('nav.matches')) ?></span></a>
</div>
<?php if ($unassigned): ?>
<section class="card attention"><h2><?= e(t('comp.unassigned')) ?></h2>
  <form method="post" action="/admin/competition?cat=<?= $cid ?>" class="form grid-3"><?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <?= Ui::field('team_id', t('ui.team'), 'select', ['required' => true, 'options' => array_column($unassigned, 'name', 'id')]) ?>
    <?= Ui::field('group_id', t('ui.group'), 'select', ['required' => true, 'options' => array_column($groups, 'code', 'id')]) ?>
    <button class="btn btn-primary" type="submit"><?= e(t('comp.assign')) ?></button>
  </form>
</section>
<?php endif; ?>
<div class="group-grid">
<?php foreach ($groups as $g): $st = $standings[$g['id']]; ?>
  <section class="card standings">
    <h2><?= e(t('ui.group')) ?> <?= e($g['code']) ?> <small class="muted"><?= count($g['teams']) ?>/<?= (int)$cat['teams_per_group'] ?></small><?= $st['complete'] ? ' ' . status_badge('finalized') : '' ?></h2>
    <div class="table-wrap"><table class="table compact"><thead><tr><th>#</th><th><?= e(t('ui.team')) ?></th><th>P</th><th>GD</th><th>Pts</th><th>FP</th><th></th></tr></thead><tbody>
    <?php foreach ($st['rows'] as $row): ?><tr><td><?= (int)$row['pos'] ?></td><td><?= e($row['team']['name']) ?><?= $row['tied'] ? ' <span class="badge badge-warn">=</span>' : '' ?></td><td><?= $row['p'] ?></td><td><?= $row['gd'] ?></td><td><b><?= $row['pts'] ?></b><?= $row['ded'] ? '<small>(-' . (int)$row['ded'] . ')</small>' : '' ?></td><td><?= $row['fp'] ?></td>
      <td><details class="inline-details"><summary class="btn btn-sm btn-ghost" aria-label="<?= e(t('ui.manage')) ?>">⋯</summary><div class="pop">
        <form method="post" action="/admin/competition?cat=<?= $cid ?>" class="form inline"><?= csrf_field() ?><input type="hidden" name="action" value="deduct"><input type="hidden" name="team_id" value="<?= (int)$row['team']['id'] ?>"><input type="number" name="points" min="1" max="30" required aria-label="points" class="w-sm"><input name="reason" required maxlength="255" placeholder="<?= e(t('ui.reason')) ?>" aria-label="<?= e(t('ui.reason')) ?>"><button class="btn btn-sm btn-danger"><?= e(t('comp.deduct')) ?></button></form>
        <form method="post" action="/admin/competition?cat=<?= $cid ?>" class="form inline"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="team_id" value="<?= (int)$row['team']['id'] ?>"><select name="group_id" aria-label="<?= e(t('ui.group')) ?>"><option value=""><?= e(t('comp.remove_from_group')) ?></option><?php foreach ($groups as $g2): ?><option value="<?= (int)$g2['id'] ?>"><?= e($g2['code']) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-ghost"><?= e(t('comp.move')) ?></button></form>
      </div></details></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php $tiedIds = array_map(fn($x) => (int)$x['team']['id'], array_filter($st['rows'], fn($x) => $x['tied'])); if ($tiedIds): ?>
      <form method="post" action="/admin/competition?cat=<?= $cid ?>" class="form inline" data-confirm="<?= e(t('comp.lots_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="lots"><input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>"><?php foreach ($tiedIds as $tid): ?><input type="hidden" name="team_ids[]" value="<?= $tid ?>"><?php endforeach; ?><input name="reason" required maxlength="255" placeholder="<?= e(t('ui.reason')) ?>" aria-label="<?= e(t('ui.reason')) ?>"><button class="btn btn-sm btn-gold"><?= icon('shuffle') ?><?= e(t('comp.draw_lots')) ?></button></form>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>
<?php if (!$groups): ?><?= $act('ensure_groups', t('comp.create_groups'), 'primary') ?><?php endif; ?>
<section class="section">
  <h2><?= e(t('nav.bracket')) ?></h2>
  <?php foreach ($bracket as $div => $stages): ?>
    <h3 class="division div-<?= e($div) ?>"><?= e(strtoupper($div)) ?></h3>
    <div class="table-wrap"><table class="table compact"><thead><tr><th><?= e(t('ui.code')) ?></th><th><?= e(t('bracket.home_source')) ?></th><th><?= e(t('bracket.away_source')) ?></th><th><?= e(t('ui.status')) ?></th><th></th></tr></thead><tbody>
    <?php foreach (['qf', 'sf', 'third', 'final'] as $s): foreach ($stages[$s] ?? [] as $m): ?>
      <tr><td><?= e($m['bracket_code']) ?></td><td><?= e($m['home_source']) ?> <small class="muted"><?= e((string)$m['home_name']) ?></small></td><td><?= e($m['away_source']) ?> <small class="muted"><?= e((string)$m['away_name']) ?></small></td><td><?= status_badge($m['status']) ?></td><td><a class="btn btn-sm btn-ghost" href="/admin/matches/<?= (int)$m['id'] ?>"><?= e(t('ui.manage')) ?></a></td></tr>
    <?php endforeach; endforeach; ?></tbody></table></div>
  <?php endforeach; ?>
  <?php if (!$bracket): echo Ui::empty(t('bracket.none'), 'bracket'); endif; ?>
</section>
