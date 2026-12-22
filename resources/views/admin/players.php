<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.players'), t('admin.players_total', ['n' => $total])) ?>
<form class="filters" method="get" action="/admin/players">
  <select name="status" data-autosubmit aria-label="<?= e(t('ui.status')) ?>"><option value=""><?= e(t('ui.all')) ?></option><?php foreach (['submitted', 'approved', 'rejected', 'ineligible', 'draft'] as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(t('status.' . $s)) ?></option><?php endforeach; ?></select>
  <select name="team" data-autosubmit aria-label="<?= e(t('ui.team')) ?>"><option value=""><?= e(t('ui.all_teams')) ?></option><?php foreach ($teams as $tm): ?><option value="<?= (int)$tm['id'] ?>"<?= (int)$team === (int)$tm['id'] ? ' selected' : '' ?>><?= e($tm['name']) ?></option><?php endforeach; ?></select>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ui.search_player')) ?>" maxlength="60"><button class="btn btn-secondary" type="submit"><?= icon('search') ?></button>
</form>
<section class="card">
<?= Ui::table(['name' => t('ui.name'), 'team' => t('ui.team'), 'class' => t('player.type'), 'status' => t('ui.status'), 'elig' => t('player.eligibility'), 'sync' => t('player.sync'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
    'name' => e($r['full_name']) . ($r['designation'] === 'captain' ? ' <abbr title="Captain">C</abbr>' : '') . '<small class="d-block muted">#' . (int)$r['jersey_home'] . '/' . (int)$r['jersey_away'] . ' · ' . e(t('via.' . $r['submitted_via'])) . '</small>',
    'class' => e(t('class.' . $r['classification'])),
    'status' => status_badge($r['status']),
    'elig' => status_badge($r['eligibility_status']),
    'sync' => ($r['sync_status'] === 'synced' && $r['id_sync'] === 'synced') ? icon('check') : status_badge('pending_sync'),
    'act' => '<a class="btn btn-sm btn-secondary" href="/admin/players/' . (int)$r['id'] . '">' . e(t('ui.review')) . '</a>',
    default => null,
}, t('admin.no_players')) ?>
<?= Ui::pagination($page, $total, 50, '/admin/players?status=' . rawurlencode($status) . '&team=' . (int)$team . '&q=' . rawurlencode($q)) ?>
</section>
