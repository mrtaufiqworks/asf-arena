<?php
/** Shared player registration fields. $mode: new | edit | self | invite. $reg optional. */
use App\Helpers\Ui;
$mode = $mode ?? 'new';
$r = $reg ?? [];
$v = fn(string $k, $d = '') => old($k, (string)($r[$k] ?? $d));
?>
<?php if (in_array($mode, ['new', 'invite'], true)): ?>
<fieldset><legend><?= e(t('player.identity')) ?></legend>
  <div class="grid-2">
  <?= Ui::field('full_name', t('ui.full_name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper', 'autocomplete' => 'off', 'wide' => true, 'help' => t('player.name_help')]) ?>
  <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'placeholder' => '000000-00-0000', 'autocomplete' => 'off']) ?>
  </div>
</fieldset>
<?php endif; ?>
<fieldset><legend><?= e(t('player.contact')) ?></legend>
  <div class="grid-2">
  <?= Ui::field('phone', t('ui.phone'), 'tel', ['required' => true, 'maxlength' => 16, 'data-format' => 'phone', 'value' => old('phone')]) ?>
  <?= Ui::field('email', t('ui.email'), 'email', ['required' => true, 'maxlength' => 190, 'value' => old('email')]) ?>
  <?= Ui::field('emergency_name', t('player.emergency_name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper', 'value' => old('emergency_name')]) ?>
  <?= Ui::field('emergency_phone', t('player.emergency_phone'), 'tel', ['required' => true, 'maxlength' => 16, 'data-format' => 'phone', 'value' => old('emergency_phone')]) ?>
  </div>
</fieldset>
<fieldset><legend><?= e(t('player.school_spm')) ?></legend>
  <div class="grid-2">
  <?php if ($mode !== 'self'): ?>
  <?= Ui::field('original_school_id', t('player.original_school'), 'select', ['options' => $schools, 'value' => $v('original_school_id'), 'blank' => t('player.school_not_listed'), 'help' => t('player.school_help')]) ?>
  <?= Ui::field('original_school_text', t('player.original_school_other'), 'text', ['maxlength' => 150, 'data-format' => 'upper', 'value' => $v('original_school_text'), 'help' => t('player.school_other_help')]) ?>
  <?php endif; ?>
  <?= Ui::field('spm_year', t('player.spm_year'), 'number', ['required' => true, 'min' => 1990, 'max' => 2100, 'value' => $v('spm_year')]) ?>
  <?= Ui::field('spm_no', t('player.spm_no'), 'text', ['required' => true, 'maxlength' => 40, 'autocomplete' => 'off', 'value' => old('spm_no')]) ?>
  <?= Ui::field('spm_cert', t('player.spm_cert'), 'file', ['required' => in_array($mode, ['new', 'invite', 'self'], true), 'accept' => 'application/pdf,image/jpeg,image/png', 'help' => t('upload.doc_hint')]) ?>
  <?= Ui::field('mykad_copy', t('player.mykad_copy'), 'file', ['accept' => 'application/pdf,image/jpeg,image/png', 'help' => t('ui.optional')]) ?>
  </div>
</fieldset>
<fieldset><legend><?= e(t('player.playing')) ?></legend>
  <div class="grid-3">
  <?php if ($mode !== 'self'): ?>
  <?= Ui::field('jersey_home', t('player.jersey_home'), 'number', ['required' => true, 'min' => 0, 'max' => 99, 'inputmode' => 'numeric', 'value' => $v('jersey_home')]) ?>
  <?= Ui::field('jersey_away', t('player.jersey_away'), 'number', ['required' => true, 'min' => 0, 'max' => 99, 'inputmode' => 'numeric', 'value' => $v('jersey_away')]) ?>
  <?php endif; ?>
  <?= Ui::field('position_primary', t('player.position_primary'), 'select', ['options' => ['GK' => 'GK', 'DF' => 'DF', 'MF' => 'MF', 'FW' => 'FW'], 'value' => $v('position_primary'), 'blank' => t('ui.optional')]) ?>
  <?= Ui::field('position_secondary', t('player.position_secondary'), 'select', ['options' => ['GK' => 'GK', 'DF' => 'DF', 'MF' => 'MF', 'FW' => 'FW'], 'value' => $v('position_secondary'), 'blank' => t('ui.optional')]) ?>
  <?= Ui::field('photo', t('player.photo'), 'file', ['required' => in_array($mode, ['new', 'invite', 'self'], true), 'accept' => 'image/jpeg,image/png', 'help' => t('upload.image_hint')]) ?>
  </div>
</fieldset>
<fieldset><legend><?= e(t('player.declarations')) ?></legend>
  <?= Ui::field('health_declaration', t('player.health'), 'select', ['required' => true, 'options' => ['fit' => t('health.fit'), 'fit_with_condition' => t('health.fit_with_condition')], 'value' => old('health_declaration')]) ?>
  <?= Ui::field('health_notes', t('player.health_notes'), 'textarea', ['maxlength' => 500, 'rows' => 2, 'help' => t('player.health_notes_help'), 'value' => old('health_notes')]) ?>
  <?= Ui::field('consent_data', t('consent.data_processing'), 'checkbox', ['required' => true]) ?>
  <?= Ui::field('consent_health', t('consent.health'), 'checkbox', ['required' => true]) ?>
  <?= Ui::field('consent_rules', t('consent.rules'), 'checkbox', ['required' => true]) ?>
  <?= Ui::field('consent_publication', t('consent.publication'), 'checkbox', ['checked' => true]) ?>
</fieldset>
