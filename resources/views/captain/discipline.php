<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.discipline')) ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('disc.suspensions')) ?></h2>
    <?= Ui::table(['player' => t('ui.player'), 'type' => t('disc.type'), 'served' => t('disc.served'), 'status' => t('ui.status'), 'act' => ''], $d['suspensions'], function ($r, $k) {
        return match ($k) {
            'player' => '#' . (int)$r['jersey_home'] . ' ' . e($r['full_name']),
            'type' => e(t('susp.' . $r['stype'])) . ($r['stype'] === 'matches' ? ' ×' . (int)$r['matches_total'] : '') . '<small class="d-block muted">' . e(t('susp_src.' . $r['source'])) . '</small>',
            'served' => (int)$r['matches_served'] . ' / ' . (int)$r['matches_total'],
            'status' => status_badge($r['status']),
            'act' => $r['status'] === 'active' ? '<details class="inline-details"><summary class="btn btn-sm btn-ghost">' . e(t('appeal.submit')) . '</summary><form method="post" action="/captain/appeals" class="form">' . csrf_field() . '<input type="hidden" name="suspension_id" value="' . (int)$r['id'] . '"><textarea name="reason" required minlength="10" maxlength="2000" rows="3" aria-label="' . e(t('ui.reason')) . '"></textarea><button class="btn btn-sm btn-secondary" type="submit">' . e(t('ui.submit')) . '</button></form></details>' : '',
            default => null,
        };
    }, t('disc.no_suspensions')) ?>
    <p class="small muted"><?= e(t('appeal.note')) ?></p>
  </section>
  <section class="card">
    <h2><?= e(t('disc.cards')) ?></h2>
    <?= Ui::table(['match_no' => t('ui.match'), 'player' => t('ui.player'), 'etype' => t('disc.card'), 'minute_display' => t('ui.minute')], $d['cards'], fn($r, $k) => match ($k) { 'player' => '#' . (int)$r['jersey_home'] . ' ' . e($r['full_name']), 'etype' => '<span class="card-chip ' . e($r['etype']) . '"></span>' . e(t('event.' . $r['etype'])), 'match_no' => '#' . (int)$r['match_no'], default => null }, t('disc.no_cards')) ?>
  </section>
</div>
<div class="two-col">
  <section class="card"><h2><?= e(t('appeal.title')) ?></h2><?= Ui::table(['created_at' => t('ui.date'), 'status' => t('ui.status'), 'decision_note' => t('ui.decision')], $appeals, fn($r, $k) => $k === 'status' ? status_badge($r['status']) : ($k === 'created_at' ? e(kl($r['created_at'], 'd M')) : null), t('appeal.none')) ?></section>
  <section class="card"><h2><?= e(t('protest.title')) ?></h2><?= Ui::table(['match_no' => t('ui.match'), 'status' => t('ui.status'), 'decision_note' => t('ui.decision')], $protests, fn($r, $k) => $k === 'status' ? status_badge($r['status']) : ($k === 'match_no' ? '#' . (int)$r['match_no'] : null), t('protest.none')) ?></section>
</div>
