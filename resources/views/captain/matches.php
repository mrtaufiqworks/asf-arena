<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.matches')) ?>
<?php if (!$rows): echo Ui::empty(t('matches.none'), 'calendar'); endif; ?>
<div class="card-grid">
<?php foreach ($rows as $m): ?>
  <div class="match-wrap"><?= Ui::matchCard($m) ?><a class="btn btn-sm btn-secondary" href="/captain/matches/<?= (int)$m['id'] ?>"><?= e(t('captain.match_actions')) ?></a></div>
<?php endforeach; ?>
</div>
