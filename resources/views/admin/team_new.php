<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('team.manual_register'), t('team.manual_help')) ?>
<form method="post" action="/admin/teams/new" enctype="multipart/form-data" class="form card"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= e($idem) ?>">
  <div class="grid-2">
    <?= Ui::field('captain_user_id', t('team.captain'), 'select', ['required' => true, 'options' => array_combine(array_column($captains, 'id'), array_map(fn($c) => $c['display_name'] . ' (' . $c['birth_year'] . ')', $captains))]) ?>
    <?= Ui::field('category_id', t('ui.category'), 'select', ['required' => true, 'options' => array_column($cats, 'name', 'id')]) ?>
    <?= Ui::field('school_id', t('team.school'), 'select', ['required' => true, 'options' => $hosts]) ?>
    <?= Ui::field('name', t('team.name'), 'text', ['required' => true, 'maxlength' => 80, 'data-format' => 'upper']) ?>
    <?= Ui::field('logo', t('team.logo'), 'file', ['required' => true, 'accept' => 'image/png,image/jpeg']) ?>
    <?= Ui::field('home_colour', t('team.home_colour'), 'text', ['required' => true, 'maxlength' => 40]) ?>
    <?= Ui::field('away_colour', t('team.away_colour'), 'text', ['required' => true, 'maxlength' => 40]) ?>
    <?= Ui::field('manager_name', t('team.manager_name'), 'text', ['required' => true, 'maxlength' => 150]) ?>
    <?= Ui::field('manager_phone', t('team.manager_phone'), 'tel', ['required' => true, 'data-format' => 'phone', 'maxlength' => 16]) ?>
    <?= Ui::field('captain_jersey_home', t('player.jersey_home'), 'number', ['required' => true, 'min' => 0, 'max' => 99]) ?>
    <?= Ui::field('captain_jersey_away', t('player.jersey_away'), 'number', ['required' => true, 'min' => 0, 'max' => 99]) ?>
    <?= Ui::field('captain_spm_year', t('player.spm_year'), 'number', ['required' => true, 'min' => 1990, 'max' => 2100]) ?>
    <?= Ui::field('pay_kind', t('pay.kind'), 'select', ['required' => true, 'options' => ['deposit' => t('pay.kind_deposit'), 'full' => t('pay.kind_full')], 'no_blank' => true]) ?>
    <?= Ui::field('pay_method', t('pay.method'), 'select', ['required' => true, 'options' => ['bank' => t('pay.bank'), 'qr' => t('pay.qr')], 'no_blank' => true]) ?>
    <?= Ui::field('pay_reference', t('pay.reference'), 'text', ['maxlength' => 80]) ?>
    <?= Ui::field('evidence[]', t('pay.evidence'), 'file', ['multiple' => true, 'accept' => 'application/pdf,image/jpeg,image/png', 'help' => t('team.manual_evidence_help')]) ?>
  </div>
  <button class="btn btn-primary" type="submit"><?= e(t('ui.create')) ?></button>
</form>
