<?php use App\Helpers\Ui; $id = (int)$e['id']; $act = fn($a, $label, $v = 'secondary', $c = null) => Ui::action('/admin/editions/' . $id . '/action', $label, $v, ['fields' => ['action' => $a], 'confirm' => $c]); ?>
<?= Ui::pageHead($e['name'], t('status.' . $e['status'])) ?>
<div class="actions wrap-actions">
  <?php if ($e['status'] !== 'active'): ?><?= !$e['policy_reviewed_at'] ? $act('review_policies', t('edition.review_policies'), 'gold', t('edition.review_confirm')) : $act('activate', t('edition.activate'), 'primary', t('edition.activate_confirm')) ?><?php else: ?><?= $act('archive', t('edition.archive'), 'ghost', t('edition.archive_confirm')) ?><?php endif; ?>
  <?= $act('reevaluate', t('edition.reevaluate')) ?>
  <?= $act('generate_certificates', t('cert.generate') . ' (' . $certs . ')') ?>
  <?= (int)$e['certificates_published'] ? $act('unpublish_certificates', t('cert.unpublish'), 'ghost') : $act('publish_certificates', t('cert.publish'), 'secondary', t('cert.publish_confirm')) ?>
</div>
<?php if (!$e['policy_reviewed_at']): ?>
<section class="card attention"><h2><?= icon('alert') ?><?= e(t('edition.policy_title')) ?></h2><p class="small"><?= e(t('edition.policy_intro')) ?></p>
  <ul class="issues"><?php foreach ($policy as $k => $label): ?><li><b><?= e(t($label)) ?>:</b> <code><?= e(is_array($rules[$k]) ? json_encode($rules[$k]) : var_export($rules[$k], true)) ?></code></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('edition.details')) ?></h2>
    <form method="post" action="/admin/editions/<?= $id ?>" class="form"><?= csrf_field() ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'value' => $e['name'], 'maxlength' => 120]) ?>
      <div class="grid-2"><?= Ui::field('start_date', t('edition.start'), 'date', ['value' => (string)$e['start_date']]) ?><?= Ui::field('end_date', t('edition.end'), 'date', ['value' => (string)$e['end_date'], 'help' => t('edition.end_help')]) ?></div>
      <?= Ui::field('is_published', t('edition.published'), 'checkbox', ['checked' => (int)$e['is_published'] === 1]) ?>
      <?= Ui::field('is_historical', t('edition.historical_entry'), 'checkbox', ['checked' => (int)$e['is_historical'] === 1]) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
    <?= Ui::dl([t('tour.teams') => (string)$totals['teams'], t('tour.matches') => (string)$totals['matches'], t('tour.max_players') => (string)$totals['players'], t('tour.champions') => (string)$totals['champions']]) ?>
  </section>
  <section class="card">
    <h2><?= e(t('tour.windows')) ?></h2>
    <form method="post" action="/admin/editions/<?= $id ?>/windows" class="form"><?= csrf_field() ?>
      <?php foreach ($windows as $w => $row): ?>
        <div class="grid-2"><?= Ui::field($w . '_start', t('window.' . $w) . ' — ' . t('ui.opens'), 'datetime-local', ['value' => kl_input($row['starts_at'] ?? null)]) ?><?= Ui::field($w . '_end', t('ui.closes'), 'datetime-local', ['value' => kl_input($row['ends_at'] ?? null)]) ?></div>
      <?php endforeach; ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
  </section>
</div>
<section class="card">
  <h2><?= e(t('tour.categories')) ?></h2>
  <?= Ui::table(['code' => t('ui.code'), 'name' => t('ui.name'), 'birth_year' => t('tour.birth_year'), 'max_teams' => t('tour.max_teams'), 'groups' => t('cat.groups')], $cats, fn($r, $k) => $k === 'groups' ? (int)$r['group_count'] . ' × ' . (int)$r['teams_per_group'] : null, t('cat.none')) ?>
  <details><summary class="btn btn-sm btn-ghost"><?= icon('plus') ?><?= e(t('cat.add_edit')) ?></summary>
  <form method="post" action="/admin/editions/<?= $id ?>/categories" class="form grid-4"><?= csrf_field() ?>
    <?= Ui::field('category_id', t('cat.existing'), 'select', ['options' => array_column($cats, 'code', 'id'), 'blank' => t('cat.new')]) ?>
    <?= Ui::field('code', t('ui.code'), 'text', ['required' => true, 'maxlength' => 20, 'placeholder' => 'ASF08', 'data-format' => 'upper']) ?>
    <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 80, 'placeholder' => 'ASF 08']) ?>
    <?= Ui::field('birth_year', t('tour.birth_year'), 'number', ['required' => true, 'min' => 1990, 'max' => 2100]) ?>
    <?= Ui::field('max_teams', t('tour.max_teams'), 'number', ['required' => true, 'value' => '16', 'min' => 2, 'max' => 64]) ?>
    <?= Ui::field('group_count', t('cat.group_count'), 'number', ['required' => true, 'value' => '4', 'min' => 1, 'max' => 8]) ?>
    <?= Ui::field('teams_per_group', t('cat.teams_per_group'), 'number', ['required' => true, 'value' => '4', 'min' => 2, 'max' => 8]) ?>
    <?= Ui::field('sort_order', t('ui.order'), 'number', ['value' => '0']) ?>
    <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
  </form></details>
</section>
<section class="card">
  <h2><?= e(t('rules.title')) ?></h2>
  <p class="small muted"><?= e(t('rules.versioned_help')) ?></p>
  <form method="post" action="/admin/editions/<?= $id ?>/rules" class="form"><?= csrf_field() ?>
    <?= Ui::field('category_id', t('rules.scope'), 'select', ['options' => array_column($cats, 'code', 'id'), 'blank' => t('rules.all_categories')]) ?>
    <div class="grid-4">
      <?php foreach (['squad_min', 'squad_max', 'import_max', 'lineup_min', 'lineup_max', 'min_players_continue', 'normal_sub_opportunities', 'walkover_grace_minutes', 'halftime_min_minutes', 'halftime_max_minutes', 'protest_deadline_minutes', 'checkin_radius_m', 'qr_rotate_seconds', 'checkin_entry_seconds', 'third_place_duration', 'schedule_buffer_minutes'] as $k): ?>
        <?= Ui::field($k, t('rule.' . $k), 'number', ['value' => (string)$rules[$k]]) ?>
      <?php endforeach; ?>
      <?= Ui::field('fee', t('pay.fee') . ' (RM)', 'text', ['value' => money_input($rules['fee_sen'])]) ?>
      <?= Ui::field('deposit', t('pay.deposit') . ' (RM)', 'text', ['value' => money_input($rules['deposit_sen'])]) ?>
      <?= Ui::field('protest_fee', t('protest.fee') . ' (RM)', 'text', ['value' => money_input($rules['protest_fee_sen'])]) ?>
      <?php foreach (['group', 'qf', 'sf', 'final', 'third'] as $st): ?><?= Ui::field('dur_' . $st, t('rule.half_minutes') . ' · ' . t('stage.' . $st), 'number', ['value' => (string)$rules['durations'][$st]]) ?><?php endforeach; ?>
      <?php foreach (['qf', 'sf', 'final', 'third'] as $st): ?><?= Ui::field('kicks_' . $st, t('rule.shootout_kicks') . ' · ' . t('stage.' . $st), 'number', ['value' => (string)$rules['shootout_kicks'][$st]]) ?><?php endforeach; ?>
      <?php foreach ($rules['fair_play_weights'] as $w => $v): ?><?= Ui::field('fp_' . $w, t('rule.fp_' . $w), 'number', ['value' => (string)$v]) ?><?php endforeach; ?>
    </div>
    <?= Ui::field('shootout_sudden_death', t('rule.sudden_death'), 'checkbox', ['checked' => (bool)$rules['shootout_sudden_death']]) ?>
    <?= Ui::field('walkovers_count_for_discipline', t('rule.walkovers_discipline'), 'checkbox', ['checked' => (bool)$rules['walkovers_count_for_discipline']]) ?>
    <?= Ui::field('reason', t('rules.change_note'), 'text', ['required' => true, 'maxlength' => 255]) ?>
    <button class="btn btn-primary" type="submit"><?= e(t('rules.save_version')) ?></button>
  </form>
  <details><summary class="btn btn-sm btn-ghost"><?= e(t('rules.knockout')) ?></summary>
    <form method="post" action="/admin/editions/<?= $id ?>/knockout" class="form"><?= csrf_field() ?>
      <textarea name="knockout_json" rows="14" class="mono" aria-label="knockout"><?= e(json_encode($rules['knockout'], JSON_PRETTY_PRINT)) ?></textarea>
      <?= Ui::field('reason', t('rules.change_note'), 'text', ['required' => true, 'maxlength' => 255]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
  </details>
  <h3><?= e(t('rules.history')) ?></h3>
  <?= Ui::table(['created_at' => t('ui.date'), 'version' => 'v', 'category_id' => t('ui.category'), 'note' => t('ui.note')], $versions, fn($r, $k) => $k === 'created_at' ? e(kl($r['created_at'])) : ($k === 'category_id' ? e($r['category_id'] ? (string)$r['category_id'] : t('rules.all_categories')) : null), t('rules.defaults_only')) ?>
</section>
