<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.my_matches'), $any ? t('marshal.all_matches') : t('marshal.assigned_only'), '<a class="btn btn-secondary" href="/marshal/checkin">' . icon('qr') . '<span>' . e(t('nav.checkin')) . '</span></a>') ?>
<?= Ui::tabs(['today' => [t('marshal.today'), '?show=today'], 'open' => [t('marshal.open'), '?show=open'], 'all' => [t('ui.all'), '?show=all']], $show) ?>
<?php if ($sessions): ?><div class="card info-row"><?= icon('qr') ?><span><?= e(t('marshal.open_sessions', ['n' => count($sessions)])) ?></span><?php foreach ($sessions as $s): ?><a class="btn btn-sm btn-ghost" href="/marshal/checkin/<?= (int)$s['id'] ?>/display"><?= e($s['venue']) ?></a><?php endforeach; ?></div><?php endif; ?>
<?php if (!$rows): echo Ui::empty(t('marshal.no_matches'), 'whistle'); endif; ?>
<div class="console-list">
<?php foreach ($rows as $m): ?>
  <a class="console-item<?= in_array($m['status'], ['first_half', 'second_half', 'half_time'], true) ? ' is-live' : '' ?>" href="/marshal/match/<?= (int)$m['id'] ?>">
    <span class="ci-time"><?= e(kl($m['scheduled_at'], 'H:i')) ?><small><?= e($m['field_name'] ?? '') ?></small></span>
    <span class="ci-teams"><b><?= e($m['home_name'] ?? $m['home_source'] ?? '—') ?></b><b><?= e($m['away_name'] ?? $m['away_source'] ?? '—') ?></b></span>
    <span class="ci-score"><?= in_array($m['status'], ['scheduled', 'preparation', 'awaiting_lineup', 'ready'], true) ? '' : (int)$m['home_score'] . '–' . (int)$m['away_score'] ?></span>
    <span class="ci-status"><?= status_badge($m['status']) ?><small>#<?= (int)$m['match_no'] ?> · <?= e($m['cat_code']) ?></small></span>
  </a>
<?php endforeach; ?>
</div>
