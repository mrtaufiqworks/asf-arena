<?php use App\Helpers\Ui;
$ev = []; foreach ($evidence as $e) { $ev[$e['case_type'] . ':' . $e['case_id']][] = $e; }
$evLinks = fn(string $type, int $id) => implode(' ', array_map(fn($x) => '<a class="btn btn-sm btn-ghost" href="/admin/documents/' . (int)$x['document_id'] . '" target="_blank" rel="noopener">' . icon(str_starts_with($x['mime'], 'video') ? 'video' : ($x['mime'] === 'application/pdf' ? 'file' : 'image')) . '</a>', $ev[$type . ':' . $id] ?? []));
$act = fn(array $fields, string $l, string $v = 'secondary', bool $reason = true) => Ui::action('/admin/discipline', $l, $v, ['fields' => $fields, 'reason' => $reason, 'size' => 'btn-sm']);
?>
<?= Ui::pageHead(t('nav.discipline')) ?>
<section class="card">
  <h2><?= e(t('protest.title')) ?></h2>
  <?= Ui::table(['match_no' => t('ui.match'), 'team' => t('ui.team'), 'reason' => t('ui.reason'), 'ev' => t('protest.evidence'), 'status' => t('ui.status'), 'act' => ''], $protests, fn($r, $k) => match ($k) {
      'match_no' => '<a href="/admin/matches/' . (int)$r['match_id'] . '">#' . (int)$r['match_no'] . '</a>', 'reason' => e($r['reason']), 'ev' => $evLinks('protest', (int)$r['id']),
      'status' => status_badge($r['status']) . ($r['status'] === 'pending_payment' ? '<small class="d-block muted">' . e(t('protest.awaiting_fee')) . '</small>' : ''),
      'act' => $r['status'] === 'under_review' ? $act(['action' => 'protest', 'id' => $r['id'], 'decision' => 'upheld'], t('status.upheld'), 'primary') . $act(['action' => 'protest', 'id' => $r['id'], 'decision' => 'rejected'], t('ui.reject'), 'ghost') : e((string)$r['decision_note']),
      default => null,
  }, t('protest.none')) ?>
</section>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('appeal.title')) ?></h2>
    <?= Ui::table(['team' => t('ui.team'), 'full_name' => t('ui.player'), 'reason' => t('ui.reason'), 'status' => t('ui.status'), 'act' => ''], $appeals, fn($r, $k) => match ($k) { 'reason' => e(mb_strimwidth($r['reason'], 0, 160, '…')), 'status' => status_badge($r['status']), 'act' => $r['status'] === 'under_review' ? $act(['action' => 'appeal', 'id' => $r['id'], 'decision' => 'upheld'], t('status.upheld'), 'primary') . $act(['action' => 'appeal', 'id' => $r['id'], 'decision' => 'rejected'], t('ui.reject'), 'ghost') : e((string)$r['decision_note']), default => null }, t('appeal.none')) ?>
  </section>
  <section class="card">
    <h2><?= e(t('nav.incidents')) ?></h2>
    <?= Ui::table(['created_at' => t('ui.date'), 'match_no' => t('ui.match'), 'itype' => t('incident.type'), 'description' => t('incident.description'), 'ev' => t('incident.evidence'), 'act' => ''], $incidents, fn($r, $k) => match ($k) { 'created_at' => e(kl($r['created_at'], 'd M H:i')) . '<small class="d-block muted">' . e($r['display_name']) . '</small>', 'match_no' => $r['match_no'] ? '#' . (int)$r['match_no'] : '—', 'itype' => e(t('incident.' . $r['itype'])), 'description' => e(mb_strimwidth($r['description'], 0, 160, '…')), 'ev' => $evLinks('incident', (int)$r['id']), 'act' => $r['status'] === 'open' ? $act(['action' => 'incident_close', 'id' => $r['id']], t('incident.close'), 'secondary') : status_badge('closed'), default => null }, t('incident.none')) ?>
  </section>
</div>
<section class="card">
  <h2><?= e(t('disc.suspensions')) ?></h2>
  <?= Ui::table(['team' => t('ui.team'), 'full_name' => t('ui.player'), 'type' => t('disc.type'), 'served' => t('disc.served'), 'status' => t('ui.status'), 'act' => ''], $susp, fn($r, $k) => match ($k) { 'type' => e(t('susp.' . $r['stype'])) . '<small class="d-block muted">' . e(t('susp_src.' . $r['source'])) . ($r['reason'] ? ' · ' . e($r['reason']) : '') . '</small>', 'served' => (int)$r['matches_served'] . '/' . (int)$r['matches_total'], 'status' => status_badge($r['status']), 'act' => $r['status'] === 'active' ? $act(['action' => 'overturn', 'suspension_id' => $r['id']], t('disc.overturn'), 'ghost') : '', default => null }, t('disc.no_suspensions')) ?>
  <details><summary class="btn btn-sm btn-ghost"><?= icon('plus') ?><?= e(t('disc.add_sanction')) ?></summary>
    <form method="post" action="/admin/discipline" class="form grid-3"><?= csrf_field() ?><input type="hidden" name="action" value="suspend">
      <?= Ui::field('registration_id', t('ui.player'), 'select', ['required' => true, 'options' => array_column(array_map(fn($p) => ['id' => $p['id'], 'l' => $p['team'] . ' #' . $p['jersey_home'] . ' ' . $p['full_name']], $players), 'l', 'id')]) ?>
      <?= Ui::field('matches', t('disc.matches'), 'number', ['required' => true, 'min' => 1, 'max' => 50, 'value' => '1']) ?>
      <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
      <button class="btn btn-danger" type="submit"><?= e(t('disc.add_sanction')) ?></button>
    </form>
  </details>
</section>
<section class="card">
  <h2><?= e(t('disc.blacklist')) ?></h2>
  <?= Ui::table(['who' => t('ui.target'), 'reason' => t('ui.reason'), 'ends_at' => t('disc.until'), 'act' => ''], $blacklists, fn($r, $k) => match ($k) { 'who' => e((string)($r['full_name'] ?? $r['school'])), 'ends_at' => e(kl($r['ends_at'], 'd M Y')) . ($r['revoked_at'] ? ' <span class="badge badge-muted">' . e(t('disc.revoked')) . '</span>' : ''), 'act' => !$r['revoked_at'] && $r['ends_at'] > now_utc() ? $act(['action' => 'blacklist_revoke', 'id' => $r['id']], t('disc.revoke'), 'ghost') : '', default => null }, t('disc.no_blacklist')) ?>
  <form method="post" action="/admin/discipline" class="form grid-4"><?= csrf_field() ?><input type="hidden" name="action" value="blacklist">
    <?= Ui::field('registration_id', t('ui.player'), 'select', ['options' => array_column(array_map(fn($p) => ['id' => $p['id'], 'l' => $p['team'] . ' #' . $p['jersey_home'] . ' ' . $p['full_name']], $players), 'l', 'id')]) ?>
    <?= Ui::field('ends_at', t('disc.until'), 'datetime-local', ['required' => true]) ?>
    <?= Ui::field('reason', t('ui.reason'), 'text', ['required' => true, 'maxlength' => 255]) ?>
    <button class="btn btn-danger" type="submit"><?= e(t('disc.add_blacklist')) ?></button>
  </form>
</section>
