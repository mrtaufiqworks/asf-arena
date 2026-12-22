<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.past_editions')) ?>
<div class="card-grid">
<?php foreach ($rows as $e): ?>
  <a class="card edition-card" href="/?edition=<?= (int)$e['year'] ?>">
    <p class="eyebrow"><?= e(t('status.' . $e['status'])) ?></p>
    <h2><?= e($e['name']) ?></h2>
    <p class="chips"><?php foreach ($e['cats'] as $c): ?><span class="chip"><?= e($c['code']) ?> · <?= (int)$c['birth_year'] ?></span><?php endforeach; ?></p>
    <p class="muted"><?= e(t('editions.teams', ['n' => $e['teams']])) ?></p>
  </a>
<?php endforeach; ?>
</div>
<?php if (!$rows) { echo Ui::empty(t('editions.none'), 'flag'); } ?>
