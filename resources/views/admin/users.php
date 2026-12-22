<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.users')) ?>
<?= Ui::tabs(['marshal' => [t('role.marshal'), '?role=marshal'], 'admin' => [t('role.admin'), '?role=admin'], 'super_admin' => [t('role.super_admin'), '?role=super_admin'], 'captain' => [t('role.captain'), '?role=captain']], $role) ?>
<div class="two-col">
  <section class="card">
    <?= Ui::table(['display_name' => t('ui.name'), 'email_hint' => t('ui.email'), 'status' => t('ui.status'), 'mfa' => 'MFA', 'last_login_at' => t('account.last_login'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
        'status' => status_badge($r['status']), 'mfa' => (int)$r['mfa_enabled'] ? icon('check') : '—', 'last_login_at' => e(kl($r['last_login_at'], 'd M H:i')),
        'act' => '<a class="btn btn-sm btn-secondary" href="/admin/users/' . (int)$r['id'] . '">' . e(t('ui.manage')) . '</a>', default => null,
    }) ?>
  </section>
  <section class="card">
    <h2><?= e(t('users.create')) ?></h2>
    <p class="small muted"><?= e(t('users.create_help')) ?></p>
    <form method="post" action="/admin/users" class="form"><?= csrf_field() ?>
      <?= Ui::field('role', t('ui.role'), 'select', ['required' => true, 'options' => $isSuper ? ['marshal' => t('role.marshal'), 'admin' => t('role.admin')] : ['marshal' => t('role.marshal')], 'no_blank' => true]) ?>
      <?= Ui::field('name', t('ui.full_name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper']) ?>
      <?= Ui::field('email', t('ui.email'), 'email', ['required' => true, 'maxlength' => 190]) ?>
      <?= Ui::field('phone', t('ui.phone'), 'tel', ['maxlength' => 16, 'data-format' => 'phone']) ?>
      <button class="btn btn-primary" type="submit"><?= icon('mail') ?><span><?= e(t('users.invite')) ?></span></button>
    </form>
  </section>
</div>
