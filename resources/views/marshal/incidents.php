<?php use App\Helpers\Ui; $types = ['fighting', 'impersonation', 'unauthorized_participation', 'misconduct', 'rule_violation', 'abandonment', 'other']; ?>
<?= Ui::pageHead(t('nav.incidents')) ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('incident.new')) ?></h2>
    <form method="post" action="/marshal/incidents" enctype="multipart/form-data" class="form"><?= csrf_field() ?>
      <?= Ui::field('match_id', t('ui.match'), 'select', ['options' => array_combine(array_column($matches, 'id'), array_map(fn($m) => '#' . $m['match_no'], $matches)), 'value' => (string)($_GET['match'] ?? ''), 'blank' => t('incident.no_match')]) ?>
      <?= Ui::field('itype', t('incident.type'), 'select', ['required' => true, 'options' => array_combine($types, array_map(fn($x) => t('incident.' . $x), $types))]) ?>
      <?= Ui::field('description', t('incident.description'), 'textarea', ['required' => true, 'maxlength' => 4000, 'rows' => 5]) ?>
      <?= Ui::field('evidence[]', t('incident.evidence'), 'file', ['multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png']) ?>
      <?= Ui::field('video', t('protest.video'), 'file', ['accept' => 'video/mp4,video/quicktime,video/webm', 'help' => t('protest.video_help')]) ?>
      <button class="btn btn-danger" type="submit"><?= icon('alert') ?><span><?= e(t('incident.submit')) ?></span></button>
    </form>
  </section>
  <section class="card">
    <h2><?= e(t('incident.mine')) ?></h2>
    <?= Ui::table(['created_at' => t('ui.date'), 'match_no' => t('ui.match'), 'itype' => t('incident.type'), 'status' => t('ui.status')], $mine, fn($r, $k) => match ($k) { 'created_at' => e(kl($r['created_at'], 'd M H:i')), 'match_no' => $r['match_no'] ? '#' . (int)$r['match_no'] : '—', 'itype' => e(t('incident.' . $r['itype'])), 'status' => status_badge($r['status']), default => null }, t('incident.none')) ?>
  </section>
</div>
