<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.teams')) ?>
<form class="filters" method="get" action="/teams"><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ui.search_team')) ?>" maxlength="60"><button class="btn btn-secondary" type="submit"><?= icon('search') ?><span class="sr"><?= e(t('ui.search')) ?></span></button></form>
<?php if (!$teams): echo Ui::empty(t('teams.none'), 'shield'); endif; ?>
<?php foreach ($cats as $c): $list = array_filter($teams, fn($t) => (int)$t['category_id'] === (int)$c['id']); if (!$list) { continue; } ?>
<section class="section">
  <h2><?= e($c['name']) ?></h2>
  <div class="team-grid">
  <?php foreach ($list as $t): $isOpen = $open === $t['public_id']; ?>
    <article class="card team-card<?= $isOpen ? ' open' : '' ?>" id="t-<?= e($t['public_id']) ?>">
      <a class="team-head" href="?team=<?= e($isOpen ? '' : $t['public_id']) ?><?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>#t-<?= e($t['public_id']) ?>" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
        <?= Ui::teamBadge($t['name'], $t['logo_path'], 'lg') ?>
        <span class="muted"><?= e($t['school']) ?></span>
      </a>
      <?php if ($isOpen): ?>
        <div class="team-body">
        <ul class="kit-info">
          <li><span class="kit-label"><?= e(t('team.home_kit')) ?></span><b><?= e($t['home_colour']) ?></b></li>
          <li><span class="kit-label"><?= e(t('team.away_kit')) ?></span><b><?= e($t['away_colour']) ?></b></li>
        </ul>
        <?php if (!$roster): echo Ui::empty(t('team.no_players'), 'users'); endif; ?>
        <ul class="roster roster-grid">
        <?php foreach ($roster as $p): ?>
          <li><span class="num"><?= (int)$p['jersey_home'] ?></span>
            <?php if ((int)$p['publish_consent'] && $p['public_photo_path']): ?><img class="avatar" src="<?= e($p['public_photo_path']) ?>" alt="" loading="lazy" width="32" height="32"><?php endif; ?>
            <span class="roster-name"><?php if ((int)$p['publish_consent']): ?><a href="/player/<?= e($p['ipid']) ?>"><?= e($p['full_name']) ?></a><?php else: ?><?= e($p['full_name']) ?><?php endif; ?></span>
            <?= $p['designation'] === 'captain' ? '<abbr class="tag tag-c" title="Captain">C</abbr>' : '' ?><?= $p['classification'] === 'import' ? '<span class="tag">IMP</span>' : '' ?>
          </li>
        <?php endforeach; ?>
        </ul>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
