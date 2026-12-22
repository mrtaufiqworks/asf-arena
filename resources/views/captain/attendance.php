<?php use App\Helpers\Ui; $n = count(array_filter($rows, fn($r) => $r['checked_at'])); ?>
<?= Ui::pageHead(t('nav.attendance'), t('checkin.today_date', ['date' => kl_today()])) ?>
<div class="kpi-row compact"><div data-att-count><?= Ui::kpi(t('checkin.checked_in'), $n . ' / ' . count($rows), 'qr') ?></div></div>
<section class="card">
  <ul class="att-list" data-attendance-poll>
  <?php foreach ($rows as $r): ?>
    <li data-reg="<?= (int)$r['id'] ?>" class="<?= $r['checked_at'] ? 'in' : 'out' ?>"><span class="num"><?= (int)$r['jersey_home'] ?></span><span class="who"><?= e($r['full_name']) ?></span><span class="att-state"><?= $r['checked_at'] ? icon('check') . e(kl($r['checked_at'], 'H:i')) : e(t('checkin.not_yet')) ?></span></li>
  <?php endforeach; ?>
  </ul>
  <?php if (!$rows): echo Ui::empty(t('squad.empty'), 'users'); endif; ?>
</section>
