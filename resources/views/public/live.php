<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.live'), t('live.subtitle')) ?>
<div class="live-tools"><button class="btn btn-ghost btn-sm" type="button" data-sound-toggle><?= icon('bell') ?><span><?= e(t('live.sound')) ?></span></button></div>
<div class="card-grid" data-live-list data-live-poll="<?= e((string)($ed['year'] ?? '')) ?>">
<?php if (!$rows): echo Ui::empty(t('live.none'), 'live'); endif; ?>
<?php foreach ($rows as $m) { echo Ui::matchCard($m); } ?>
</div>
