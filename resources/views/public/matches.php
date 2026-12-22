<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.matches'), $ed['name']) ?>
<form class="filters" method="get" action="/matches">
  <select name="cat" aria-label="<?= e(t('ui.category')) ?>" data-autosubmit><option value=""><?= e(t('ui.all_categories')) ?></option><?php foreach ($cats as $c): ?><option value="<?= e($c['code']) ?>"<?= $filters['cat'] === $c['code'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="status" aria-label="<?= e(t('ui.status')) ?>" data-autosubmit>
    <?php foreach (['' => t('ui.all'), 'live' => t('filter.live'), 'upcoming' => t('filter.upcoming'), 'results' => t('filter.results')] as $k => $v): ?><option value="<?= e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>
  <input type="date" name="date" value="<?= e($filters['date']) ?>" aria-label="<?= e(t('ui.date')) ?>" data-autosubmit>
  <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('ui.search_team')) ?>" maxlength="60">
  <button class="btn btn-secondary" type="submit"><?= icon('search') ?><span class="sr"><?= e(t('ui.search')) ?></span></button>
</form>
<?php if (!$days): echo Ui::empty(t('matches.none'), 'calendar'); endif; ?>
<?php foreach ($days as $day => $ms): ?>
  <section class="section">
    <h2 class="day-head"><?= e($day === 'tbd' ? t('matches.tbd') : date('l, d F Y', strtotime($day))) ?></h2>
    <div class="card-grid" data-live-list><?php foreach ($ms as $m) { echo Ui::matchCard($m); } ?></div>
  </section>
<?php endforeach; ?>
