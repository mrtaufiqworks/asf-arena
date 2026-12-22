<?php use App\Helpers\Ui; $id = (int)$u['id']; $act = fn(string $a, string $l, string $v = 'secondary', array $o = []) => Ui::action('/admin/users/' . $id . '/action', $l, $v, $o + ['fields' => ['action' => $a]]); ?>
<?= Ui::pageHead($u['display_name'], t('role.' . $u['role']) . ' · ' . $u['email_hint']) ?>
<div class="actions wrap-actions">
  <?= $u['status'] === 'active' ? $act('suspend', t('users.suspend'), 'danger', ['reason' => true, 'confirm' => t('users.suspend')]) : $act('activate', t('ui.activate'), 'primary', ['reason' => true]) ?>
  <?= $act('revoke_sessions', t('users.revoke_sessions') . ' (' . count($sessions) . ')', 'ghost', ['reason' => true]) ?>
  <?php if (in_array($u['role'], ['admin', 'marshal'], true)): ?><?= $act('resend_invite', t('users.resend_invite'), 'ghost') ?><?php endif; ?>
  <?php if ($isSuper && (int)$u['mfa_enabled']): ?><?= $act('reset_mfa', t('users.reset_mfa'), 'danger', ['reason' => true, 'confirm' => t('users.reset_mfa_confirm')]) ?><?php endif; ?>
</div>
<section class="card">
  <h2><?= e(t('users.permissions')) ?></h2>
  <?php if (in_array($u['role'], ['super_admin', 'captain'], true)): ?><p class="muted"><?= e(t('users.perm_fixed')) ?></p><?php else: ?>
  <div class="table-wrap"><table class="table compact"><thead><tr><th><?= e(t('users.permission')) ?></th><th><?= e(t('users.default')) ?></th><th><?= e(t('users.override')) ?></th></tr></thead><tbody>
  <?php foreach ($catalog as $code => $desc): $def = in_array($code, $defaults, true); $ov = $overrides[$code] ?? null; ?>
    <tr><td><code><?= e($code) ?></code><small class="d-block muted"><?= e($desc) ?></small></td><td><?= $def ? icon('check') : '—' ?></td>
    <td><form method="post" action="/admin/users/<?= $id ?>/action" class="form inline"><?= csrf_field() ?><input type="hidden" name="action" value="permission"><input type="hidden" name="code" value="<?= e($code) ?>">
      <select name="effect" aria-label="<?= e($code) ?>" data-autosubmit><option value=""<?= $ov === null ? ' selected' : '' ?>><?= e(t('users.inherit')) ?></option><option value="grant"<?= $ov === 'grant' ? ' selected' : '' ?>><?= e(t('users.grant')) ?></option><option value="deny"<?= $ov === 'deny' ? ' selected' : '' ?>><?= e(t('users.deny')) ?></option></select></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p class="small muted"><?= e(t('users.perm_stepup')) ?></p>
  <?php endif; ?>
</section>
