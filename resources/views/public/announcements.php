<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.announcements')) ?>
<?php if (!$rows): echo Ui::empty(t('ann.none'), 'megaphone'); endif; ?>
<div class="card-stack">
<?php foreach ($rows as $a): ?>
  <article class="card ann<?= (int)$a['is_pinned'] ? ' pinned' : '' ?>">
    <time><?= e(kl($a['published_at'], 'd M Y, H:i')) ?></time>
    <h2><?= e(locale() === 'en' ? $a['title_en'] : $a['title_ms']) ?></h2>
    <div class="prose"><?php foreach (preg_split('/\R{2,}/', locale() === 'en' ? $a['body_en'] : $a['body_ms']) as $p): ?><p><?= nl2br(e($p)) ?></p><?php endforeach; ?></div>
  </article>
<?php endforeach; ?>
</div>
