<?php
use App\Helpers\Ui;
$banner = (string)setting('banner_path', '');
$hasBanner = (bool)preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $banner);
$isLive = fn(array $m) => in_array($m['status'], ['first_half', 'half_time', 'second_half', 'penalty_shootout', 'interrupted'], true);
$isDone = fn(array $m) => in_array($m['status'], ['finalized', 'walkover', 'awaiting_result', 'disputed', 'full_time'], true);
$a0 = $ann[0] ?? null;
?>
<?php if ($preseason):
  $winState = function (?array $w): array {
      if (!$w) { return ['badge-muted', t('home.tba'), '']; }
      $now = now_utc();
      if ($now < $w['starts_at']) { return ['badge-info', t('home.reg_soon'), kl($w['starts_at'], 'd M Y')]; }
      if ($now <= $w['ends_at']) { return ['badge-ok', t('home.reg_open'), t('home.until', ['date' => kl($w['ends_at'], 'd M Y')])]; }
      return ['badge-muted', t('home.reg_closed'), ''];
  };
?>
<section class="hero-band bleed welcome" aria-label="<?= e($ed['name'] ?? 'ALL STARS FIESTA') ?>">
  <div class="welcome-grid">
    <div class="welcome-copy<?= $hasBanner ? ' has-img' : '' ?>">
      <?php if ($hasBanner): ?><img class="tile-img" src="<?= e($banner) ?>" alt="" fetchpriority="high"><?php endif; ?>
      <span class="welcome-tag"><?= e($ed['name'] ?? 'ALL STARS FIESTA') ?></span>
      <h1><?= e(t('home.headline')) ?></h1>
      <p class="welcome-lead"><?= e(t('home.lead')) ?></p>
      <div class="hero-actions">
        <!--<a class="btn btn-accent" href="/register-team"><?= icon('plus') ?><?= e(t('nav.register_team')) ?></a>-->
        <a class="btn btn-outline-light" href="/tournament"><?= e(t('home.info')) ?></a>
      </div>
    </div>
    <aside class="widget welcome-card" aria-label="<?= e(t('home.info')) ?>">
      <div class="widget-head"><?= icon('calendar') ?><div><b><?= e(t('home.info')) ?></b><small><?= e($ed['name'] ?? 'ALL STARS FIESTA') ?></small></div></div>
      <dl class="welcome-facts">
        <div><dt><?= e(t('home.dates')) ?></dt><dd><?= !empty($ed['start_date']) ? e(date('d M Y', strtotime($ed['start_date'])) . (!empty($ed['end_date']) && $ed['end_date'] !== $ed['start_date'] ? ' – ' . date('d M Y', strtotime($ed['end_date'])) : '')) : '<span class="muted">' . e(t('home.tba')) . '</span>' ?></dd></div>
        <?php foreach (['team', 'player'] as $w): [$cls, $label, $when] = $winState($windows[$w] ?? null); ?>
        <div><dt><?= e(t('window.' . $w)) ?></dt><dd><?php if (empty($windows[$w])): ?><span class="muted"><?= e($label) ?></span><?php else: ?><span class="badge <?= $cls ?>"><?= e($label) ?></span><?php if ($when !== ''): ?> <small class="muted"><?= e($when) ?></small><?php endif; ?><?php endif; ?></dd></div>
        <?php endforeach; ?>
        <div><dt><?= e(t('ui.category')) ?></dt><dd><?php if ($cats): ?><span class="chips"><?php foreach ($cats as $c): ?><span class="chip"><b><?= e($c['code']) ?></b>&nbsp;<?= e(t('home.born', ['year' => $c['birth_year']])) ?></span><?php endforeach; ?></span><?php else: ?><span class="muted"><?= e(t('home.tba')) ?></span><?php endif; ?></dd></div>
      </dl>
      <a class="widget-foot" href="/register-team"><?= e(t('home.how')) ?> →</a>
    </aside>
  </div>
</section>
<?php else: ?>
<section class="hero-band bleed" aria-label="<?= e($ed['name'] ?? 'ASF ARENA') ?>">
  <div class="mosaic<?= $hasStandings ? '' : ' no-widget' ?>">
    <?php if ($feature): $live = $isLive($feature); $done = $isDone($feature); ?>
    <a class="tile tile-feature<?= $hasBanner ? ' has-img' : '' ?>" href="/match/<?= e($feature['public_id']) ?>" data-match="<?= e($feature['public_id']) ?>">
      <?php if ($hasBanner): ?><img class="tile-img" src="<?= e($banner) ?>" alt="" fetchpriority="high"><?php endif; ?>
      <span class="tile-tag<?= $live ? ' live' : '' ?>"><?= $live ? '<span class="live-dot"></span>' . e(t('home.live_now')) : e($done ? t('home.results') : t('home.upcoming')) ?></span>
      <div class="feature-match">
        <div class="fm-team"><?= Ui::teamBadge($feature['home_name'] ?? $feature['home_source'] ?? '—', $feature['home_logo'] ?? null, 'xl') ?></div>
        <div class="fm-mid">
          <?php if ($live || $done): ?><span class="fm-score"><?= (int)$feature['home_score'] ?><i>–</i><?= (int)$feature['away_score'] ?></span>
          <?php else: ?><span class="fm-time"><?= e(kl($feature['scheduled_at'], 'H:i')) ?></span><span class="fm-date"><?= e(kl($feature['scheduled_at'], 'D, d M')) ?></span><?php endif; ?>
        </div>
        <div class="fm-team"><?= Ui::teamBadge($feature['away_name'] ?? $feature['away_source'] ?? '—', $feature['away_logo'] ?? null, 'xl') ?></div>
      </div>
      <div class="tile-caption">
        <span class="tile-kicker"><?= e(($feature['cat_code'] ?? '') . ' · ' . t('stage.' . $feature['stage']) . (!empty($feature['group_code']) ? ' · ' . t('ui.group') . ' ' . $feature['group_code'] : '')) ?></span>
        <h1><?= e(t('home.headline')) ?></h1>
      </div>
    </a>
    <?php else: ?>
    <div class="tile tile-feature<?= $hasBanner ? ' has-img' : '' ?>">
      <?php if ($hasBanner): ?><img class="tile-img" src="<?= e($banner) ?>" alt="" fetchpriority="high"><?php endif; ?>
      <span class="tile-tag"><?= e($ed['name'] ?? 'ALL STARS FIESTA') ?></span>
      <div class="tile-caption">
        <span class="tile-kicker"><?= e(t('home.lead')) ?></span>
        <h1><?= e(t('home.headline')) ?></h1>
        <div class="hero-actions"><a class="btn btn-accent" href="/register-team"><?= e(t('nav.register_team')) ?></a></div>
      </div>
    </div>
    <?php endif; ?>

    <a class="tile tile-side" href="<?= $a0 ? '/announcements' : '/tournament' ?>">
      <span class="tile-tag"><?= e($a0 ? t('nav.announcements') : t('nav.tournament')) ?></span>
      <div class="tile-caption">
        <h2><?= e($a0 ? (locale() === 'en' ? $a0['title_en'] : $a0['title_ms']) : ($ed['name'] ?? 'ALL STARS FIESTA')) ?></h2>
        <?php if (!$a0 && $cats): ?><p class="tile-cats"><?php foreach ($cats as $c): ?><span><b><?= e($c['code']) ?></b> <?= e(t('home.born', ['year' => $c['birth_year']])) ?></span><?php endforeach; ?></p><?php endif; ?>
      </div>
    </a>
    <a class="tile tile-side alt" href="/bracket">
      <span class="tile-tag"><?= e(t('nav.bracket')) ?></span>
      <div class="tile-caption"><h2>LEGEND · MASTER · AMATEUR</h2><span class="tile-more"><?= e(t('ui.view_all')) ?> <?= icon('bracket') ?></span></div>
    </a>

    <?php if ($hasStandings): ?>
    <aside class="widget standings-widget" aria-label="<?= e(t('nav.standings')) ?>">
      <div class="widget-head"><?= icon('list') ?><div><b><?= e(t('nav.standings')) ?></b><small><?= e($ed['name'] ?? '') ?></small></div></div>
      <?php if ($mini): ?>
      <div class="pill-tabs" role="tablist">
        <?php foreach ($mini as $i => $mc): ?><input type="radio" name="sw" id="sw<?= $i ?>"<?= $i === 0 ? ' checked' : '' ?>><label for="sw<?= $i ?>"><?= e($mc['cat']['code']) ?></label><?php endforeach; ?>
        <?php foreach ($mini as $i => $mc): ?>
        <div class="pill-panel">
          <?php if (!$mc['groups']): ?><p class="muted small"><?= e(t('standings.none')) ?></p><?php endif; ?>
          <?php foreach ($mc['groups'] as $st): ?>
          <table class="mini-table">
            <thead><tr><th colspan="2"><?= e(t('ui.group')) ?> <?= e($st['group']['code']) ?></th><th>P</th><th>GD</th><th>Pts</th></tr></thead>
            <tbody><?php foreach ($st['rows'] as $r): ?><tr class="pos-<?= (int)$r['pos'] ?>"><td class="rank"><?= (int)$r['pos'] ?></td><td><?= Ui::teamBadge($r['team']['name'], $r['team']['logo_path'], 'sm') ?></td><td><?= $r['p'] ?></td><td><?= $r['gd'] > 0 ? '+' : '' ?><?= $r['gd'] ?></td><td><b><?= $r['pts'] ?></b></td></tr><?php endforeach; ?></tbody>
          </table>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?><p class="muted small"><?= e(t('standings.none')) ?></p><?php endif; ?>
      <a class="widget-foot" href="/standings"><?= e(t('nav.standings')) ?> <?= icon('list') ?></a>
    </aside>
    <?php endif; ?>
  </div>

  <?php $strip = array_slice($live ?: $upcoming, 0, 4); if ($strip): ?>
  <div class="strip" data-live-list>
    <?php foreach ($strip as $m): ?>
    <a class="strip-item" href="/match/<?= e($m['public_id']) ?>" data-match="<?= e($m['public_id']) ?>">
      <span class="strip-time"><?= $isLive($m) ? '<span class="live-dot"></span>' . (int)$m['home_score'] . '–' . (int)$m['away_score'] : e(kl($m['scheduled_at'], 'H:i')) ?></span>
      <span class="strip-teams"><b><?= e($m['home_name'] ?? $m['home_source'] ?? '—') ?></b><b><?= e($m['away_name'] ?? $m['away_source'] ?? '—') ?></b></span>
      <span class="strip-meta"><?= e(($m['cat_code'] ?? '') . ' · ' . ($m['field_name'] ?? '')) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="tiles-band bleed" aria-label="<?= e(t('nav.more')) ?>">
  <h2 class="band-title"><?= e(t('home.hub')) ?></h2>
  <div class="quick-grid">
    <a class="quick" href="/live"><?= icon('live') ?><span><?= e(t('nav.live')) ?></span></a>
    <a class="quick" href="/matches"><?= icon('calendar') ?><span><?= e(t('nav.matches')) ?></span></a>
    <a class="quick" href="/standings"><?= icon('list') ?><span><?= e(t('nav.standings')) ?></span></a>
    <a class="quick" href="/bracket"><?= icon('bracket') ?><span><?= e(t('nav.bracket')) ?></span></a>
    <a class="quick" href="/top-scorers"><?= icon('ball') ?><span><?= e(t('nav.top_scorers')) ?></span></a>
    <a class="quick" href="/teams"><?= icon('shield') ?><span><?= e(t('nav.teams')) ?></span></a>
    <a class="quick" href="/awards"><?= icon('trophy') ?><span><?= e(t('nav.awards')) ?></span></a>
    <a class="quick" href="/register-team"><?= icon('plus') ?><span><?= e(t('nav.register_team')) ?></span></a>
  </div>
</section>

<?php if (!$preseason): ?>
<section class="section">
  <div class="section-head"><h2 class="section-title"><a href="/matches?status=upcoming"><?= e(t('home.upcoming')) ?> <?= icon('calendar') ?></a></h2></div>
  <?php if ($upcoming): ?><div class="card-grid"><?php foreach ($upcoming as $m) { echo Ui::matchCard($m); } ?></div><?php else: echo Ui::empty(t('home.no_upcoming'), 'calendar'); endif; ?>
</section>

<section class="section">
  <div class="section-head"><h2 class="section-title"><a href="/matches?status=results"><?= e(t('home.results')) ?> <?= icon('ball') ?></a></h2></div>
  <?php if ($recent): ?><div class="card-grid"><?php foreach ($recent as $m) { echo Ui::matchCard($m); } ?></div><?php else: echo Ui::empty(t('home.no_results'), 'ball'); endif; ?>
</section>
<?php endif; ?>

<?php if ($ann): ?>
<section class="section">
  <div class="section-head"><h2 class="section-title"><a href="/announcements"><?= e(t('nav.announcements')) ?> <?= icon('megaphone') ?></a></h2></div>
  <div class="news-grid"><?php foreach ($ann as $a): ?>
    <article class="news-card<?= (int)$a['is_pinned'] ? ' pinned' : '' ?>">
      <div class="news-media"><?= icon('megaphone') ?></div>
      <h3><?= e(locale() === 'en' ? $a['title_en'] : $a['title_ms']) ?></h3>
      <p><?= e(mb_strimwidth(locale() === 'en' ? $a['body_en'] : $a['body_ms'], 0, 160, '…')) ?></p>
      <span class="news-cat"><?= e(kl($a['published_at'], 'd M Y')) ?></span>
    </article>
  <?php endforeach; ?></div>
</section>
<?php endif; ?>
