<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.checkin'), t('checkin.today_date', ['date' => kl_today()])) ?>
<div class="kpi-row compact"><?= Ui::kpi(t('checkin.checked_in'), (int)($stats['n'] ?? 0), 'qr') ?><?= Ui::kpi(t('checkin.manual'), (int)($stats['manual'] ?? 0), 'edit') ?></div>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('checkin.open_session')) ?></h2>
    <form method="post" action="/marshal/checkin/open" class="form"><?= csrf_field() ?>
      <?= Ui::field('venue_id', t('ui.venue'), 'select', ['required' => true, 'options' => array_column($venues, 'name', 'id'), 'no_blank' => count($venues) === 1]) ?>
      <?= Ui::field('closes_at', t('checkin.closes_at'), 'datetime-local', ['required' => true, 'value' => kl(gmdate('Y-m-d H:i:s', time() + 4 * 3600), 'Y-m-d\TH:i')]) ?>
      <button class="btn btn-primary" type="submit"><?= icon('qr') ?><span><?= e(t('checkin.start')) ?></span></button>
    </form>
    <h3><?= e(t('checkin.sessions_today')) ?></h3>
    <?= Ui::table(['venue' => t('ui.venue'), 'status' => t('ui.status'), 'closes_at' => t('ui.closes'), 'act' => ''], $sessions, fn($r, $k) => match ($k) {
        'status' => status_badge($r['status'] === 'open' && $r['closes_at'] > now_utc() ? 'open' : 'closed'),
        'closes_at' => e(kl($r['closes_at'], 'H:i')),
        'act' => $r['status'] === 'open' ? '<a class="btn btn-sm btn-secondary" href="/marshal/checkin/' . (int)$r['id'] . '/display">' . icon('qr') . e(t('checkin.display')) . '</a> ' . Ui::action('/marshal/checkin/' . (int)$r['id'] . '/close', t('ui.close'), 'ghost', ['size' => 'btn-sm', 'confirm' => t('checkin.close_confirm')]) : '',
        default => null,
    }, t('checkin.no_sessions')) ?>
  </section>
  <?php if ($canManual): ?>
  <section class="card" data-manual-checkin>
    <h2><?= e(t('checkin.manual')) ?></h2>
    <div class="filters">
      <select data-manual-team aria-label="<?= e(t('ui.team')) ?>"><option value=""><?= e(t('ui.team')) ?></option><?php foreach ($teams as $tm): ?><option value="<?= (int)$tm['id'] ?>"><?= e($tm['name']) ?></option><?php endforeach; ?></select>
      <input type="search" data-manual-q placeholder="<?= e(t('checkin.search_hint')) ?>" maxlength="60" aria-label="<?= e(t('ui.search')) ?>">
    </div>
    <ul class="manual-results" data-manual-results></ul>
    <p class="small muted"><?= e(t('checkin.manual_hint')) ?></p>
  </section>
  <?php endif; ?>
</div>
<script src="<?= asset('js/marshal-checkin.js') ?>" defer></script>
