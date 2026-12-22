<?php use App\Helpers\Ui; use App\Core\View; ?>
<?= Ui::pageHead(t('nav.stats'), $provisional ? t('stats.provisional') : t('stats.official')) ?>
<?= View::partial('partials/cat_tabs', ['cats' => $cats, 'cat' => $cat]) ?>
<form class="filters" method="get" action="/stats">
  <input type="hidden" name="cat" value="<?= e($cat['code'] ?? '') ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ui.search_player')) ?>" maxlength="60">
  <select name="sort" aria-label="<?= e(t('ui.sort')) ?>" data-autosubmit><?php foreach (['goals', 'assists', 'apps', 'minutes', 'yellow', 'red'] as $s): ?><option value="<?= $s ?>"<?= $sort === $s ? ' selected' : '' ?>><?= e(t('st.' . $s)) ?></option><?php endforeach; ?></select>
  <select name="view" aria-label="<?= e(t('ui.view')) ?>" data-autosubmit><option value=""><?= e(t('stats.official')) ?></option><option value="live"<?= $provisional ? ' selected' : '' ?>><?= e(t('stats.provisional')) ?></option></select>
  <button class="btn btn-secondary" type="submit"><?= icon('search') ?><span class="sr"><?= e(t('ui.search')) ?></span></button>
</form>
<?= Ui::table(['full_name' => t('ui.player'), 'team_name' => t('ui.team'), 'apps' => t('st.apps'), 'starts' => t('st.starts'), 'goals' => t('st.goals'), 'assists' => t('st.assists'), 'own_goals' => t('st.own_goals'), 'yellow' => t('st.yellow'), 'red' => t('st.red'), 'minutes' => t('st.minutes')], $rows, function ($r, $k) {
    if ($k === 'full_name') {
        return (int)$r['publish_consent'] ? '<a href="/player/' . e($r['identity_pid']) . '">' . e($r['full_name']) . '</a>' . ($r['classification'] === 'import' ? ' <span class="tag">IMP</span>' : '') : e($r['full_name']);
    }
    if ($k === 'minutes') {
        return e($r['minutes'] . ($r['minutes_complete'] ? '' : '*'));
    }
    return null;
}, t('stats.none'), 'sticky-first') ?>
<p class="legend muted"><?= e(t('stats.legend')) ?></p>
