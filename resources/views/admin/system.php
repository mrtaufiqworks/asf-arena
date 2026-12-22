<?php use App\Helpers\Ui; $mods = json_decode((string)$s['modules'], true) ?: []; ?>
<?= Ui::pageHead(t('nav.system'), t('sys.environment') . ': ' . strtoupper($env)) ?>
<nav class="tabs"><a class="active" href="/admin/system"><?= e(t('sys.settings')) ?></a><a href="/admin/system/health"><?= e(t('sys.health')) ?></a><a href="/admin/system/audit"><?= e(t('sys.audit')) ?></a><a href="/admin/system/jobs"><?= e(t('sys.jobs')) ?></a><a href="/admin/system/backups"><?= e(t('sys.backups')) ?></a></nav>
<?php if ($canSettings): ?>
<form method="post" action="/admin/system" enctype="multipart/form-data" class="form">
  <?= csrf_field() ?>
  <div class="two-col">
    <section class="card">
      <h2><?= e(t('sys.operations')) ?></h2>
      <?= Ui::field('maintenance_mode', t('sys.maintenance'), 'checkbox', ['checked' => $s['maintenance_mode'] === '1', 'help' => t('sys.maintenance_help')]) ?>
      <h3><?= e(t('sys.modules')) ?></h3>
      <div class="check-grid"><?php foreach (['registration', 'checkin', 'live', 'protests', 'appeals', 'certificates', 'push'] as $m): ?><label class="check"><input type="checkbox" name="module_<?= $m ?>" value="1"<?= !isset($mods[$m]) || $mods[$m] ? ' checked' : '' ?>> <?= e(t('module.' . $m)) ?></label><?php endforeach; ?></div>
      <h3><?= e(t('sys.security')) ?></h3>
      <div class="grid-2">
        <?= Ui::field('login_max_attempts', t('sys.login_attempts'), 'number', ['value' => (string)$s['login_max_attempts'], 'min' => 3, 'max' => 20]) ?>
        <?= Ui::field('login_lock_minutes', t('sys.lock_minutes'), 'number', ['value' => (string)$s['login_lock_minutes'], 'min' => 1, 'max' => 1440]) ?>
        <?= Ui::field('invitation_ttl_hours', t('sys.invite_ttl'), 'number', ['value' => (string)$s['invitation_ttl_hours'], 'min' => 1, 'max' => 720]) ?>
        <?= Ui::field('consent_text_version', t('sys.consent_version'), 'text', ['value' => (string)$s['consent_text_version'], 'maxlength' => 20]) ?>
      </div>
      <h3><?= e(t('sys.retention')) ?></h3>
      <div class="grid-3">
        <?= Ui::field('retention_document_days', t('sys.retention_docs'), 'number', ['value' => (string)$s['retention_document_days'], 'min' => 30, 'max' => 3650]) ?>
        <?= Ui::field('retention_private_days', t('sys.retention_private'), 'number', ['value' => (string)$s['retention_private_days'], 'min' => 30, 'max' => 3650]) ?>
        <?= Ui::field('backup_retention_days', t('sys.backup_retention'), 'number', ['value' => (string)$s['backup_retention_days'], 'min' => 1, 'max' => 365]) ?>
      </div>
    </section>
    <section class="card">
      <h2><?= e(t('sys.branding')) ?></h2>
      <p class="small muted"><?= e(t('sys.branding_help')) ?></p>
      <?php if ($s['logo_path']): ?><img class="brand-preview" src="<?= e($s['logo_path']) ?>" alt="" width="80" height="80"><?php endif; ?>
      <?= Ui::field('logo', t('sys.logo'), 'file', ['accept' => 'image/png,image/jpeg']) ?>
      <?= Ui::field('banner', t('sys.banner'), 'file', ['accept' => 'image/png,image/jpeg']) ?>
      <?= Ui::field('payment_qr', t('sys.payment_qr'), 'file', ['accept' => 'image/png,image/jpeg']) ?>
      <div class="grid-2"><?= Ui::field('theme_primary', t('sys.primary'), 'color', ['value' => (string)$s['theme_primary']]) ?><?= Ui::field('theme_accent', t('sys.accent'), 'color', ['value' => (string)$s['theme_accent']]) ?></div>
      <h3><?= e(t('sys.google')) ?></h3>
      <p><?= $google ? status_badge('active') . ' ' . e(t('sys.google_connected', ['at' => $google['connected_at'] ?? ''])) : status_badge('pending') . ' ' . e(t('sys.google_not_connected')) ?></p>
      <?php if ($isSuper): ?><a class="btn btn-secondary" href="/admin/system/google/connect"><?= icon('link') ?><span><?= e(t('sys.google_connect')) ?></span></a><?php endif; ?>
    </section>
  </div>
  <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
</form>
<?php endif; ?>
<?php if ($isSuper && $env !== 'production'): ?>
<section class="card danger-zone">
  <h2><?= e(t('sys.testing_reset')) ?></h2><p class="small"><?= e(t('sys.testing_reset_help')) ?></p>
  <form method="post" action="/admin/system/testing-reset" class="form inline" data-confirm="<?= e(t('sys.testing_reset')) ?>"><?= csrf_field() ?><input name="confirm" required placeholder="RESET TESTING" aria-label="confirm"><button class="btn btn-danger" type="submit"><?= e(t('sys.testing_reset')) ?></button></form>
</section>
<?php endif; ?>
