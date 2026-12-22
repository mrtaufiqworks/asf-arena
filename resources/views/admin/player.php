<?php use App\Helpers\Ui; use App\Helpers\MyKad; use App\Helpers\Phone; $id = (int)$reg['id']; $act = fn(string $a, string $l, string $v = 'secondary', array $o = []) => Ui::action('/admin/players/' . $id . '/action', $l, $v, $o + ['fields' => ['action' => $a]]); ?>
<?= Ui::pageHead($identity['full_name'], $team['name'] . ' · ' . t('class.' . $reg['classification']), $private ? '' : '<a class="btn btn-secondary" href="?reveal=1">' . icon('eye') . '<span>' . e(t('player.reveal')) . '</span></a>') ?>
<div class="actions wrap-actions">
  <?php if ($reg['status'] === 'submitted'): ?><?= $act('approve', t('player.verify_approve'), 'primary') ?><?php endif; ?>
  <?php if (in_array($reg['status'], ['submitted', 'approved', 'ineligible'], true)): ?><?= $act('reject', t('player.reject_correct'), 'danger', ['reason' => true, 'confirm' => t('ui.reject')]) ?><?php endif; ?>
  <?= $act('reevaluate', t('player.reevaluate'), 'ghost') ?>
  <?php if ($reg['designation'] !== 'captain' && !in_array($reg['status'], ['removed', 'withdrawn'], true)): ?><?= $act('remove', t('ui.remove'), 'ghost', ['reason' => true, 'confirm' => t('player.remove_confirm')]) ?><?php endif; ?>
  <?= $act('disqualify', t('player.disqualify'), 'danger', ['reason' => true, 'confirm' => t('player.disqualify')]) ?>
</div>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('player.verification')) ?></h2>
    <?= Ui::dl([
        t('ui.status') => status_badge($reg['status']) . ($reg['rejection_reason'] ? '<small class="d-block muted">' . e($reg['rejection_reason']) . '</small>' : ''),
        t('player.eligibility') => status_badge($reg['eligibility_status']) . (($rs = json_decode((string)$reg['eligibility_reasons'], true)) ? '<small class="d-block">' . e(implode(' · ', array_map('t', $rs))) . '</small>' : ''),
        t('tour.birth_year') => (int)$identity['birth_year'], t('player.original_school') => e($school), t('player.spm_year') => (int)$reg['spm_year'],
        t('player.jersey_home') . ' / ' . t('player.jersey_away') => (int)$reg['jersey_home'] . ' / ' . (int)$reg['jersey_away'],
        t('player.sync') => status_badge($reg['sync_status'] === 'synced' && $identity['sync_status'] === 'synced' ? 'synced' : 'pending_sync'),
        t('via.label') => e(t('via.' . $reg['submitted_via'])), t('ui.registered') => e(kl($reg['created_at'])),
    ]) ?>
    <?php if ($other): ?><h3><?= e(t('player.history')) ?></h3><?= Ui::table(['year' => t('ui.year'), 'name' => t('ui.team'), 'status' => t('ui.status')], $other, fn($r, $k) => $k === 'status' ? status_badge($r['status']) : null) ?><?php endif; ?>
    <h3><?= e(t('player.consents')) ?></h3>
    <?= Ui::table(['ctype' => t('ui.type'), 'granted' => t('ui.value'), 'recorded_at' => t('ui.date')], $consents, fn($r, $k) => $k === 'granted' ? ((int)$r['granted'] ? icon('check') : '—') : ($k === 'recorded_at' ? e(kl($r['recorded_at'], 'd M Y')) : ($k === 'ctype' ? e(t('consent.' . $r['ctype'])) : null))) ?>
  </section>
  <section class="card">
    <h2><?= e(t('player.private')) ?></h2>
    <?php if ($private): ?>
      <?= Ui::dl([
          t('ui.mykad') => e($private['mykad'] ? MyKad::format($private['mykad']) : '—'), t('ui.phone') => e($private['phone'] ? Phone::format($private['phone']) : '—'), t('ui.email') => e((string)$private['email']),
          t('player.spm_no') => e((string)($private['spm_no'] ?? '—')), t('player.emergency_name') => e((string)($private['emergency_name'] ?? '—')),
          t('player.emergency_phone') => e(!empty($private['emergency_phone']) ? Phone::format($private['emergency_phone']) : '—'),
          t('player.health') => e(t('health.' . ($private['health_declaration'] ?? 'fit'))), t('player.health_notes') => e((string)($private['health_notes'] ?? '')),
      ]) ?>
      <?php if ($private['mykad'] && MyKad::birthYear($private['mykad']) !== (int)$identity['birth_year']): ?><p class="bad"><?= e(t('player.dob_mismatch')) ?></p><?php endif; ?>
    <?php else: ?><p class="muted"><?= icon('lock') ?><?= e(t('player.private_masked')) ?></p><?php endif; ?>
    <h3><?= e(t('player.documents')) ?></h3>
    <ul class="doc-list"><?php foreach ($docs as $d): ?>
      <li><span><?= icon($d['mime'] === 'application/pdf' ? 'file' : 'image') ?><?= e(t('doc.' . $d['category'])) ?> <small class="muted"><?= e(number_format($d['size_bytes'] / 1024, 0)) ?> KB<?= $d['sync_status'] !== 'synced' ? ' · ' . e(t('player.processing')) : '' ?><?= (int)$d['retention_hold'] ? ' · ' . e(t('retention.held')) : '' ?></small></span>
        <span class="actions"><a class="btn btn-sm btn-secondary" href="/admin/documents/<?= (int)$d['id'] ?>" target="_blank" rel="noopener"><?= icon('eye') ?><span><?= e(t('ui.view')) ?></span></a>
        <?= Ui::action('/admin/documents/' . (int)$d['id'] . '/action', (int)$d['retention_hold'] ? t('retention.release') : t('retention.hold'), 'ghost', ['size' => 'btn-sm', 'fields' => ['action' => (int)$d['retention_hold'] ? 'release' : 'hold'], 'reason' => true]) ?></span></li>
    <?php endforeach; ?></ul>
    <p class="small muted"><?= e(t('player.doc_access_logged')) ?></p>
  </section>
</div>
