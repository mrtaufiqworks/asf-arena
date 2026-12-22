<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.editions')) ?>
<div class="two-col">
  <section class="card">
    <?= Ui::table(['year' => t('ui.year'), 'name' => t('ui.name'), 'status' => t('ui.status'), 'pub' => t('edition.published'), 'act' => ''], $rows, fn($r, $k) => match ($k) {
        'status' => status_badge($r['status']) . ((int)$r['is_historical'] ? ' <span class="badge badge-muted">' . e(t('edition.historical')) . '</span>' : ''),
        'pub' => (int)$r['is_published'] ? icon('check') : '—',
        'act' => '<a class="btn btn-sm btn-secondary" href="/admin/editions/' . (int)$r['id'] . '">' . e(t('ui.manage')) . '</a>',
        default => null,
    }) ?>
  </section>
  <section class="card">
    <h2><?= e(t('edition.new')) ?></h2>
    <form method="post" action="/admin/editions" class="form"><?= csrf_field() ?>
      <?= Ui::field('year', t('ui.year'), 'number', ['required' => true, 'min' => 2020, 'max' => 2100]) ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 120, 'placeholder' => 'ASF 2028']) ?>
      <div class="grid-2"><?= Ui::field('start_date', t('edition.start'), 'date') ?><?= Ui::field('end_date', t('edition.end'), 'date') ?></div>
      <?= Ui::field('copy_from', t('edition.copy_from'), 'select', ['options' => array_column($rows, 'name', 'id'), 'blank' => t('edition.blank'), 'help' => t('edition.copy_help')]) ?>
      <?= Ui::field('is_historical', t('edition.historical_entry'), 'checkbox', ['help' => t('edition.historical_help')]) ?>
      <button class="btn btn-primary" type="submit"><?= icon('plus') ?><span><?= e(t('ui.create')) ?></span></button>
    </form>
  </section>
</div>
