<?php
use App\Helpers\Ui;
$evIcon = ['goal' => 'ball', 'penalty_goal' => 'ball', 'own_goal' => 'ball', 'penalty_missed' => 'x', 'yellow' => 'card-y', 'second_yellow' => 'card-r', 'red' => 'card-r', 'sub_normal' => 'swap', 'sub_injury' => 'injury', 'sub_fill' => 'plus', 'injury' => 'injury', 'interruption' => 'alert', 'misconduct' => 'alert'];
?>
<section class="scoreboard" data-match-live="<?= e($m['public_id']) ?>" data-version="<?= (int)$m['version'] ?>">
  <div class="sb-meta"><span><?= e(t('stage.' . $m['stage'])) ?><?= $m['division'] ? ' · ' . e(strtoupper($m['division'])) : '' ?></span><span data-sb-status><?= status_badge($m['status']) ?></span></div>
  <div class="sb-main">
    <div class="sb-team"><?= Ui::teamBadge($snap['home']['name'], $snap['home']['logo'], 'lg') ?></div>
    <div class="sb-center">
      <div class="sb-score"><span data-sb-home><?= (int)$snap['home']['score'] ?></span><i>–</i><span data-sb-away><?= (int)$snap['away']['score'] ?></span></div>
      <div class="sb-so" data-pens="<?= e(t('match.pens')) ?>" data-sb-so<?= $snap['home']['so'] === null ? ' hidden' : '' ?>>(<?= (int)$snap['home']['so'] ?> – <?= (int)$snap['away']['so'] ?> <?= e(t('match.pens')) ?>)</div>
      <div class="sb-clock" data-clock<?= in_array($m['status'], ['first_half', 'half_time', 'second_half', 'penalty_shootout', 'interrupted'], true) ? '' : ' hidden' ?> data-seconds="<?= (int)$snap['clock']['seconds'] ?>" data-running="<?= $snap['clock']['running'] ? '1' : '0' ?>" data-half="<?= (int)$snap['clock']['half'] ?>" data-period="<?= (int)$snap['clock']['period'] ?>"><?= sprintf('%02d:%02d', intdiv($snap['clock']['seconds'], 60), $snap['clock']['seconds'] % 60) ?></div>
    </div>
    <div class="sb-team right"><?= Ui::teamBadge($snap['away']['name'], $snap['away']['logo'], 'lg right') ?></div>
  </div>
  <div class="sb-foot"><span><?= icon('calendar') ?><?= e(kl($m['scheduled_at'])) ?></span><?php if ($field): ?><span><?= icon('pin') ?><?= e($field['venue'] . ' · ' . $field['name']) ?></span><?php endif; ?><span>#<?= (int)$m['match_no'] ?></span></div>
</section>

<div class="two-col">
  <section class="card">
    <h2><?= e(t('match.timeline')) ?></h2>
    <ol class="timeline" data-timeline>
      <?php if (!$snap['events']): ?><li class="muted"><?= e(t('match.no_events')) ?></li><?php endif; ?>
      <?php foreach ($snap['events'] as $ev): ?>
        <li class="tl-<?= e($ev['side'] ?? 'mid') ?> ev-<?= e($ev['type']) ?>"><span class="tl-min"><?= $ev['minute'] !== null ? (int)$ev['minute'] . "'" : '' ?></span><?= icon($evIcon[$ev['type']] ?? 'dot') ?><span class="tl-text"><b><?= e(t('event.' . $ev['type'])) ?></b> <?= $ev['jersey'] !== null ? '#' . (int)$ev['jersey'] . ' ' : '' ?><?= e((string)$ev['player']) ?><?= $ev['related'] ? ' <small>(' . e(in_array($ev['type'], ['sub_normal', 'sub_injury'], true) ? t('match.off') . ': ' : t('match.assist') . ': ') . e($ev['related']) . ')</small>' : '' ?></span></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($so['kicks']): ?>
      <h3><?= e(t('match.shootout')) ?></h3>
      <ol class="kicks"><?php foreach ($so['kicks'] as $k): ?><li class="<?= (int)$k['team_id'] === (int)$m['home_team_id'] ? 'home' : 'away' ?> <?= $k['scored'] ? 'scored' : 'missed' ?>"><span><?= (int)$k['round_no'] ?></span><?= icon($k['scored'] ? 'check' : 'x') ?><?= e($k['full_name']) ?></li><?php endforeach; ?></ol>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('match.lineups')) ?></h2>
    <div class="lineups">
      <?php foreach (['home', 'away'] as $side): ?>
      <div>
        <h3><?= e($snap[$side]['name']) ?></h3>
        <?php if (!$snap[$side]['lineup']): ?><p class="muted"><?= e(t('match.lineup_pending')) ?></p><?php else: ?>
        <ul class="roster"><?php foreach ($snap[$side]['lineup'] as $p): ?><li class="st-<?= e($p['state']) ?>"><span class="num"><?= (int)$p['n'] ?></span><?= e($p['name']) ?><?= $p['gk'] ? ' <abbr title="' . e(t('match.goalkeeper')) . '">GK</abbr>' : '' ?><?= $p['import'] ? ' <span class="tag">IMP</span>' : '' ?></li><?php endforeach; ?></ul>
        <h4><?= e(t('match.subs')) ?></h4>
        <ul class="roster subs"><?php foreach ($snap[$side]['subs'] as $p): ?><li class="st-<?= e($p['state']) ?>"><span class="num"><?= (int)$p['n'] ?></span><?= e($p['name']) ?><?= $p['import'] ? ' <span class="tag">IMP</span>' : '' ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
