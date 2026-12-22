<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.teams'), null, '<a class="btn btn-primary" href="/admin/teams/new">' . icon('plus') . '<span>' . e(t('team.manual_register')) . '</span></a>') ?>
<form class="filters" method="get" action="/admin/teams">
  <select name="status" data-autosubmit aria-label="<?= e(t('ui.status')) ?>"><option value=""><?= e(t('ui.all')) ?></option><?php foreach (['submitted', 'approved', 'waitlisted', 'rejected', 'withdrawn', 'cancelled', 'disqualified'] as $s): ?><option value="<?= $s ?>"<?= $filters['status'] === $s ? ' selected' : '' ?>><?= e(t('status.' . $s)) ?></option><?php endforeach; ?></select>
  <select name="squad" data-autosubmit aria-label="<?= e(t('squad.status')) ?>"><option value=""><?= e(t('squad.status')) ?></option><?php foreach (['open', 'captain_confirmed', 'locked'] as $s): ?><option value="<?= $s ?>"<?= $filters['squad'] === $s ? ' selected' : '' ?>><?= e(t('status.' . $s)) ?></option><?php endforeach; ?></select>
</form>
<section class="card">
<?= Ui::table(['seq' => '#', 'team' => t('ui.team'), 'cat' => t('ui.category'), 'status' => t('ui.status'), 'squad' => t('squad.status'), 'players' => t('nav.players'), 'pay' => t('pay.title'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
    'seq' => (int)$r['registration_seq'],
    'team' => Ui::teamBadge($r['name'], $r['logo_path'], 'sm') . '<small class="d-block muted">' . e($r['school']) . '</small>',
    'status' => status_badge($r['status']),
    'squad' => status_badge($r['squad_status']),
    'players' => (int)$r['players'],
    'pay' => ($r['pay']['deposit_verified'] ? status_badge('verified') : status_badge('pending')) . '<small class="d-block muted">' . e(t('pay.outstanding')) . ': ' . e(money_rm($r['pay']['outstanding'])) . ($r['pay']['pending'] ? ' · ' . (int)$r['pay']['pending'] . ' ' . e(t('status.pending')) : '') . '</small>',
    'act' => '<a class="btn btn-sm btn-secondary" href="/admin/teams/' . (int)$r['id'] . '">' . e(t('ui.manage')) . '</a>',
    default => null,
}, t('teams.none')) ?>
</section>
