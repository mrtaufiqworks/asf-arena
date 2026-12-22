<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.' . $key)) ?>
<article class="card prose">
<?php if ($body !== ''): ?>
  <?php foreach (preg_split('/\R{2,}/', $body) as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?>
<?php else: ?>
  <p class="muted"><?= e(t('page.default_' . $key)) ?></p>
<?php endif; ?>
<?php if ($key === 'tournament' && !empty($ed)): ?>
  <h2><?= e($ed['name']) ?></h2>
  <?= Ui::dl([
      t('tour.dates') => e(($ed['start_date'] ? date('d M Y', strtotime($ed['start_date'])) : '—') . ' – ' . ($ed['end_date'] ? date('d M Y', strtotime($ed['end_date'])) : '—')),
      t('tour.format') => e(t('tour.format_carnival')),
      t('tour.teams') => e((string)$totals['teams']),
      t('tour.matches') => e((string)$totals['matches']),
      t('tour.champions') => e((string)$totals['champions']),
  ]) ?>
  <h3><?= e(t('tour.categories')) ?></h3>
  <?= Ui::table(['code' => t('ui.category'), 'birth_year' => t('tour.birth_year'), 'max_teams' => t('tour.max_teams')], $cats) ?>
  <?php if ($venues): ?><h3><?= e(t('tour.venues')) ?></h3>
  <?= Ui::table(['name' => t('ui.venue'), 'address' => t('ui.address')], $venues) ?><?php endif; ?>
  <?php if ($windows): ?><h3><?= e(t('tour.windows')) ?></h3>
  <?= Ui::table(['wtype' => t('ui.window'), 'starts_at' => t('ui.opens'), 'ends_at' => t('ui.closes')], $windows, fn($r, $k) => $k === 'wtype' ? e(t('window.' . $r['wtype'])) : e(kl($r[$k]))) ?><?php endif; ?>
<?php endif; ?>
<?php if ($key === 'contact'): ?>
  <?= Ui::dl([t('ui.email') => e((string)setting('contact_email', '—')), t('ui.phone') => e((string)setting('contact_phone', '—'))]) ?>
<?php endif; ?>
</article>
