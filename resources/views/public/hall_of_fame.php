<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.hall_of_fame')) ?>
<?php if (!$rows): echo Ui::empty(t('hof.none'), 'trophy'); endif; ?>
<?php $byYear = []; foreach ($rows as $r) { $byYear[$r['year']][] = $r; } ?>
<?php foreach ($byYear as $year => $list): ?>
<section class="section">
  <h2 class="year-head"><?= e($list[0]['edition']) ?></h2>
  <?= Ui::table(['cat' => t('ui.category'), 'atype' => t('ui.award'), 'winner' => t('ui.winner')], $list, function ($r, $k) {
      if ($k === 'atype') { return e(t('award.' . $r['atype']) . ($r['division'] ? ' · ' . strtoupper($r['division']) : '')); }
      if ($k === 'winner') { return $r['team'] ? Ui::teamBadge($r['team'], $r['logo_path'], 'sm') : e((string)$r['player']); }
      return null;
  }) ?>
</section>
<?php endforeach; ?>
