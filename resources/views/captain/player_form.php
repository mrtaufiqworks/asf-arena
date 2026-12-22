<?php use App\Helpers\Ui; use App\Core\View; ?>
<?= Ui::pageHead($title, $team['name']) ?>
<?php if ($reg && $reg['rejection_reason']): ?><div class="toast toast-error"><?= e(t('player.rejected_because')) ?>: <?= e($reg['rejection_reason']) ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="form card">
  <?= csrf_field() ?>
  <?= View::partial('partials/player_fields', ['mode' => $mode, 'reg' => $reg, 'schools' => $schools]) ?>
  <div class="actions"><button class="btn btn-primary" type="submit"><?= icon('check') ?><span><?= e(t('ui.submit')) ?></span></button><a class="btn btn-ghost" href="<?= e($cancel ?? '/captain/squad') ?>"><?= e(t('ui.cancel')) ?></a></div>
</form>
