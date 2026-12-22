<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('team.register')) ?>
<?php if (!$open): ?><div class="toast toast-error"><?= e(t('window.closed_team')) ?></div><?php endif; ?>
<?php if (!$cats): ?><?= Ui::empty(t('team.no_category_for_year'), 'flag') ?><?php else: ?>
<form method="post" action="/captain/team/register" enctype="multipart/form-data" class="form card">
  <?= csrf_field() ?><input type="hidden" name="idem" value="<?= e($idem) ?>">
  <fieldset><legend><?= e(t('team.details')) ?></legend><div class="grid-2">
    <?= Ui::field('category_id', t('ui.category'), 'select', ['required' => true, 'options' => array_column($cats, 'name', 'id'), 'no_blank' => count($cats) === 1]) ?>
    <?= Ui::field('school_id', t('team.school'), 'select', ['required' => true, 'options' => $hosts, 'help' => t('team.school_help')]) ?>
    <?= Ui::field('name', t('team.name'), 'text', ['required' => true, 'maxlength' => 80, 'data-format' => 'upper', 'help' => t('team.name_locked_help')]) ?>
    <?= Ui::field('logo', t('team.logo'), 'file', ['required' => true, 'accept' => 'image/png,image/jpeg', 'help' => t('upload.image_hint')]) ?>
    <?= Ui::field('home_colour', t('team.home_colour'), 'text', ['required' => true, 'maxlength' => 40]) ?>
    <?= Ui::field('away_colour', t('team.away_colour'), 'text', ['required' => true, 'maxlength' => 40]) ?>
    <?= Ui::field('manager_name', t('team.manager_name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper']) ?>
    <?= Ui::field('manager_phone', t('team.manager_phone'), 'tel', ['required' => true, 'maxlength' => 16, 'data-format' => 'phone']) ?>
  </div></fieldset>
  <fieldset><legend><?= e(t('team.captain_player')) ?></legend><p class="small muted"><?= e(t('team.captain_player_help')) ?></p><div class="grid-3">
    <?= Ui::field('captain_jersey_home', t('player.jersey_home'), 'number', ['required' => true, 'min' => 0, 'max' => 99]) ?>
    <?= Ui::field('captain_jersey_away', t('player.jersey_away'), 'number', ['required' => true, 'min' => 0, 'max' => 99]) ?>
    <?= Ui::field('captain_spm_year', t('player.spm_year'), 'number', ['required' => true, 'min' => 1990, 'max' => 2100]) ?>
  </div></fieldset>
  <fieldset><legend><?= e(t('pay.title')) ?></legend>
    <div class="pay-info">
      <?= Ui::dl([t('pay.fee') => e(money_rm($rules['fee_sen'])), t('pay.deposit') => e(money_rm($rules['deposit_sen']))]) ?>
      <?php if ($bank !== ''): ?><div class="bank"><?= nl2br(e($bank)) ?></div><?php endif; ?>
      <?php if ($qr !== '' && preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $qr)): ?><img class="pay-qr" src="<?= e($qr) ?>" alt="<?= e(t('pay.qr')) ?>" width="180" height="180"><?php endif; ?>
    </div>
    <div class="grid-2">
    <?= Ui::field('pay_kind', t('pay.kind'), 'select', ['required' => true, 'options' => ['deposit' => t('pay.kind_deposit') . ' (' . money_rm($rules['deposit_sen']) . ')', 'full' => t('pay.kind_full') . ' (' . money_rm($rules['fee_sen']) . ')'], 'no_blank' => true]) ?>
    <?= Ui::field('pay_method', t('pay.method'), 'select', ['required' => true, 'options' => ['bank' => t('pay.bank'), 'qr' => t('pay.qr')], 'no_blank' => true]) ?>
    <?= Ui::field('pay_reference', t('pay.reference'), 'text', ['maxlength' => 80]) ?>
    <?= Ui::field('evidence[]', t('pay.evidence'), 'file', ['required' => true, 'multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png', 'help' => t('pay.evidence_help')]) ?>
    </div>
  </fieldset>
  <fieldset><legend><?= e(t('player.declarations')) ?></legend>
    <?= Ui::field('declare_rules', t('team.declare_rules'), 'checkbox', ['required' => true]) ?>
    <?= Ui::field('declare_payment', t('team.declare_payment'), 'checkbox', ['required' => true]) ?>
    <?= Ui::field('declare_no_withdrawal', t('team.declare_no_withdrawal'), 'checkbox', ['required' => true]) ?>
  </fieldset>
  <button class="btn btn-primary" type="submit"<?= $open ? '' : ' disabled' ?>><?= icon('check') ?><span><?= e(t('team.submit')) ?></span></button>
</form>
<?php endif; ?>
