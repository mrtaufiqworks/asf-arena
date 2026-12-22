<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.captains')) ?>
<?= Ui::tabs(['pending_approval' => [t('status.pending_approval'), '?status=pending_approval'], 'pending_verification' => [t('status.pending_verification'), '?status=pending_verification'], 'active' => [t('status.active'), '?status=active'], 'rejected' => [t('status.rejected'), '?status=rejected'], 'suspended' => [t('status.suspended'), '?status=suspended']], $status) ?>
<section class="card">
<?= Ui::table(['display_name' => t('ui.name'), 'email_hint' => t('ui.email'), 'birth_year' => t('tour.birth_year'), 'created_at' => t('ui.registered'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
    'created_at' => e(kl($r['created_at'], 'd M Y')),
    'act' => '<a class="btn btn-sm btn-ghost" href="/admin/captains/' . (int)$r['id'] . '/photo" target="_blank" rel="noopener">' . icon('eye') . e(t('captain.photo')) . '</a> '
        . ($r['status'] === 'pending_approval' ? Ui::action('/admin/captains/' . (int)$r['id'] . '/decide', t('ui.approve'), 'primary', ['size' => 'btn-sm', 'fields' => ['decision' => 'approve']]) . ' ' . Ui::action('/admin/captains/' . (int)$r['id'] . '/decide', t('ui.reject'), 'danger', ['size' => 'btn-sm', 'fields' => ['decision' => 'reject'], 'reason' => true, 'confirm' => t('ui.reject')]) : ''),
    default => null,
}, t('admin.no_captains')) ?>
</section>
<p class="small muted"><?= e(t('admin.captain_check_hint')) ?></p>
