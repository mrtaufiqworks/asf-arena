<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.awards')) ?>
<?php $any = false; foreach ($data as $d): if (!$d['awards']) { continue; } $any = true; ?>
<section class="section">
  <h2><?= e($d['cat']['name']) ?></h2>
  <div class="award-grid">
  <?php foreach ($d['awards'] as $a): ?>
    <article class="card award award-<?= e($a['atype']) ?>">
      <span class="award-icon"><?= icon('trophy') ?></span>
      <h3><?= e(t('award.' . $a['atype'])) ?><?= $a['division'] ? ' · ' . e(strtoupper($a['division'])) : '' ?></h3>
      <?php if ($a['team_name']): ?><?= Ui::teamBadge($a['team_name'], $a['logo_path']) ?><?php endif; ?>
      <?php if ($a['player_name']): ?><p class="award-winner"><b><?= e($a['player_name']) ?></b><small><?= e($a['player_team']) ?></small></p><?php endif; ?>
      <?php if ($a['value_text']): ?><p class="muted"><?= e($a['value_text']) ?></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; if (!$any) { echo Ui::empty(t('awards.none'), 'trophy'); } ?>
