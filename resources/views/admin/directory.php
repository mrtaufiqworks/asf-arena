<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.directory')) ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('dir.schools')) ?></h2>
    <form class="filters" method="get" action="/admin/directory"><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ui.search')) ?>" maxlength="60"><button class="btn btn-secondary" type="submit"><?= icon('search') ?></button></form>
    <?= Ui::table(['name' => t('ui.name'), 'school_type' => t('dir.type'), 'aliases' => t('dir.aliases'), 'act' => ''], $schools, fn($r, $k) => match ($k) {
        'name' => e($r['name']) . ((int)$r['is_active'] ? '' : ' <span class="badge badge-muted">' . e(t('ui.inactive')) . '</span>'),
        'aliases' => '<small>' . e((string)$r['aliases']) . '</small>',
        'act' => $canSchool ? '<details class="inline-details"><summary class="btn btn-sm btn-ghost">' . e(t('dir.alias_add')) . '</summary><form method="post" action="/admin/schools/' . (int)$r['id'] . '/alias" class="form inline">' . csrf_field() . '<input name="alias" required maxlength="150" aria-label="alias"><button class="btn btn-sm btn-secondary">' . e(t('ui.add')) . '</button></form></details>' . Ui::action('/admin/schools/' . (int)$r['id'] . '/toggle', (int)$r['is_active'] ? t('ui.deactivate') : t('ui.activate'), 'ghost', ['size' => 'btn-sm']) : '',
        default => null,
    }) ?>
    <?php if ($canSchool): ?>
    <h3><?= e(t('dir.school_new')) ?></h3>
    <form method="post" action="/admin/schools" class="form grid-3"><?= csrf_field() ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 150, 'data-format' => 'upper']) ?>
      <?= Ui::field('school_type', t('dir.type'), 'select', ['required' => true, 'options' => ['SBP' => 'SBP', 'MRSM' => 'MRSM', 'OTHER' => t('dir.other')], 'no_blank' => true]) ?>
      <?= Ui::field('state', t('dir.state'), 'text', ['maxlength' => 40]) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.add')) ?></button>
    </form>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2><?= e(t('tour.venues')) ?></h2>
    <?php if (!$ed): echo Ui::empty(t('edition.none_active')); else: ?>
    <?= Ui::table(['name' => t('ui.name'), 'coords' => t('dir.coords'), 'checkin_radius_m' => t('dir.radius')], $venues, fn($r, $k) => $k === 'coords' ? e($r['lat'] . ', ' . $r['lng']) : null) ?>
    <?= Ui::table(['venue' => t('ui.venue'), 'code' => t('ui.code'), 'name' => t('ui.name'), 'act' => ''], $fields, fn($r, $k) => $k === 'act' && $canVenue ? Ui::action('/admin/fields/' . (int)$r['id'] . '/toggle', (int)$r['is_active'] ? t('ui.deactivate') : t('ui.activate'), 'ghost', ['size' => 'btn-sm']) : null) ?>
    <?php if ($canVenue): ?>
    <h3><?= e(t('dir.venue_save')) ?></h3>
    <form method="post" action="/admin/venues" class="form grid-2"><?= csrf_field() ?>
      <?= Ui::field('venue_id', t('dir.existing'), 'select', ['options' => array_column($venues, 'name', 'id'), 'blank' => t('ui.new')]) ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 120]) ?>
      <?= Ui::field('address', t('ui.address'), 'text', ['maxlength' => 255, 'wide' => true]) ?>
      <?= Ui::field('lat', t('dir.lat'), 'text', ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '3.0738']) ?>
      <?= Ui::field('lng', t('dir.lng'), 'text', ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '101.5183']) ?>
      <?= Ui::field('checkin_radius_m', t('dir.radius'), 'number', ['required' => true, 'value' => '300', 'min' => 50, 'max' => 5000]) ?>
      <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
    </form>
    <h3><?= e(t('dir.field_add')) ?></h3>
    <form method="post" action="/admin/fields" class="form grid-3"><?= csrf_field() ?>
      <?= Ui::field('venue_id', t('ui.venue'), 'select', ['required' => true, 'options' => array_column($venues, 'name', 'id')]) ?>
      <?= Ui::field('code', t('ui.code'), 'text', ['required' => true, 'maxlength' => 10, 'placeholder' => 'P3', 'data-format' => 'upper']) ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 80]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('ui.add')) ?></button>
    </form>
    <?php endif; endif; ?>
  </section>
</div>
