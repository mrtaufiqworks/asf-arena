<?php use App\Helpers\Ui; use App\Core\View; ?>
<?= Ui::pageHead(t('nav.top_scorers'), t('scorers.note')) ?>
<?= View::partial('partials/cat_tabs', ['cats' => $cats, 'cat' => $cat]) ?>
<?php if (!$rows): echo Ui::empty(t('scorers.none'), 'ball'); else: ?>
<ol class="leaderboard">
<?php $rank = 0; $prev = null; foreach ($rows as $i => $r): if ($r['goals'] !== $prev) { $rank = $i + 1; $prev = $r['goals']; } ?>
  <li class="<?= $rank === 1 ? 'gold' : '' ?>"><span class="rank"><?= $rank ?></span><?php if ((int)$r['publish_consent'] && $r['public_photo_path']): ?><img class="avatar" src="<?= e($r['public_photo_path']) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><span class="avatar placeholder"><?= icon('user') ?></span><?php endif; ?><span class="who"><b><?= e($r['full_name']) ?></b><small><?= e($r['team_name']) ?></small></span><span class="goals"><?= (int)$r['goals'] ?></span></li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
