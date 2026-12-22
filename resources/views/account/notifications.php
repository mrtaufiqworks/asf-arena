<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.notifications'), null, $rows ? Ui::action('/notifications/read', t('notif.mark_all'), 'ghost', ['icon' => 'check']) : '') ?>
<?php if (!$rows): echo Ui::empty(t('notif.none'), 'bell'); endif; ?>
<ul class="notif-list">
<?php foreach ($rows as $n): ?>
  <li class="<?= $n['read_at'] ? '' : 'unread' ?>"><a href="<?= e($n['link'] && preg_match('#^/(?![/\\\\])#', $n['link']) ? $n['link'] : '#') ?>"><b><?= e($n['title']) ?></b><span><?= e((string)$n['body']) ?></span><time><?= e(kl($n['created_at'])) ?></time></a></li>
<?php endforeach; ?>
</ul>
