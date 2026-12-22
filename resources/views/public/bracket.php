<?php use App\Helpers\Ui; use App\Core\View;
$label = fn($m, $side) => $m[$side . '_name'] ?? (preg_match('/^([A-H])(\d)$/', (string)$m[$side . '_source'], $x) ? t('bracket.group_rank', ['g' => $x[1], 'r' => $x[2]]) : (preg_match('/^([WL]):(\w+)$/', (string)$m[$side . '_source'], $x) ? t('bracket.' . ($x[1] === 'W' ? 'winner' : 'loser'), ['m' => $x[2]]) : '—'));
?>
<?= Ui::pageHead(t('nav.bracket')) ?>
<?= View::partial('partials/cat_tabs', ['cats' => $cats, 'cat' => $cat]) ?>
<?php if (!$bracket): echo Ui::empty(t('bracket.none'), 'bracket'); endif; ?>
<?php foreach (['legend', 'master', 'amateur'] as $div): if (empty($bracket[$div])) { continue; } ?>
<section class="section">
  <h2 class="division div-<?= e($div) ?>"><?= e(strtoupper($div)) ?></h2>
  <div class="bracket">
  <?php foreach (['qf', 'sf', 'final', 'third'] as $stage): if (empty($bracket[$div][$stage])) { continue; } ?>
    <div class="round"><h3><?= e(t('stage.' . $stage)) ?></h3>
    <?php foreach ($bracket[$div][$stage] as $m): $done = in_array($m['status'], ['finalized', 'walkover'], true); ?>
      <a class="bk-match<?= $done ? ' done' : '' ?>" href="/match/<?= e($m['public_id']) ?>">
        <span class="bk-team<?= $done && (int)$m['winner_team_id'] === (int)$m['home_team_id'] ? ' win' : '' ?>"><?= e($label($m, 'home')) ?><b><?= $done || in_array($m['status'], ['first_half','half_time','second_half'], true) ? (int)$m['home_score'] : '' ?></b></span>
        <span class="bk-team<?= $done && (int)$m['winner_team_id'] === (int)$m['away_team_id'] ? ' win' : '' ?>"><?= e($label($m, 'away')) ?><b><?= $done || in_array($m['status'], ['first_half','half_time','second_half'], true) ? (int)$m['away_score'] : '' ?></b></span>
        <small><?= e($m['bracket_code']) ?><?= $m['scheduled_at'] ? ' · ' . e(kl($m['scheduled_at'], 'd M H:i')) : '' ?><?= $m['so_home'] !== null ? ' · ' . (int)$m['so_home'] . '-' . (int)$m['so_away'] . ' ' . e(t('match.pens')) : '' ?></small>
      </a>
    <?php endforeach; ?></div>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
