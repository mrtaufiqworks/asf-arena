<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.content')) ?>
<div class="two-col">
  <section class="card">
    <h2><?= e(t('content.new_announcement')) ?></h2>
    <form method="post" action="/admin/content/announce" class="form"><?= csrf_field() ?>
      <div class="grid-2"><?= Ui::field('title_ms', t('content.title_ms'), 'text', ['required' => true, 'maxlength' => 160]) ?><?= Ui::field('title_en', t('content.title_en'), 'text', ['required' => true, 'maxlength' => 160]) ?></div>
      <?= Ui::field('body_ms', t('content.body_ms'), 'textarea', ['required' => true, 'maxlength' => 5000, 'rows' => 4]) ?>
      <?= Ui::field('body_en', t('content.body_en'), 'textarea', ['required' => true, 'maxlength' => 5000, 'rows' => 4]) ?>
      <?= Ui::field('audience', t('content.audience'), 'select', ['required' => true, 'options' => ['public' => t('content.aud_public'), 'all_users' => t('content.aud_all'), 'captains' => t('content.aud_captains'), 'category' => t('content.aud_category'), 'teams' => t('content.aud_teams'), 'marshals' => t('content.aud_marshals')], 'no_blank' => true]) ?>
      <div class="field"><span class="label"><?= e(t('content.targets')) ?></span>
        <div class="check-grid"><?php foreach ($cats as $c): ?><label class="check"><input type="checkbox" name="audience_ids[]" value="<?= (int)$c['id'] ?>"> <?= e($c['code']) ?></label><?php endforeach; ?></div>
        <details><summary class="small"><?= e(t('content.select_teams')) ?></summary><div class="check-grid"><?php foreach ($teams as $tm): ?><label class="check"><input type="checkbox" name="audience_ids[]" value="<?= (int)$tm['id'] ?>"> <?= e($tm['name']) ?></label><?php endforeach; ?></div></details>
        <small class="help"><?= e(t('content.targets_help')) ?></small></div>
      <?= Ui::field('is_public', t('content.also_public'), 'checkbox') ?>
      <?= Ui::field('is_pinned', t('content.pinned'), 'checkbox') ?>
      <button class="btn btn-primary" type="submit"><?= icon('megaphone') ?><span><?= e(t('content.publish')) ?></span></button>
    </form>
    <h3><?= e(t('nav.announcements')) ?></h3>
    <?= Ui::table(['published_at' => t('ui.date'), 'title_ms' => t('ui.title'), 'audience' => t('content.audience'), 'act' => ''], $ann, fn($r, $k) => match ($k) { 'published_at' => e($r['published_at'] ? kl($r['published_at'], 'd M H:i') : t('content.unpublished')), 'audience' => e(t('content.aud_' . match ($r['audience']) { 'all_users' => 'all', default => $r['audience'] })), 'act' => $r['published_at'] ? Ui::action('/admin/content/announcements/' . (int)$r['id'] . '/unpublish', t('admin.unpublish'), 'ghost', ['size' => 'btn-sm']) : '', default => null }) ?>
  </section>
  <section class="card">
    <h2><?= e(t('ui.sponsors')) ?></h2>
    <?= Ui::table(['name' => t('ui.name'), 'tier' => t('content.tier'), 'act' => ''], $sponsors, fn($r, $k) => $k === 'act' ? Ui::action('/admin/content/sponsors/' . (int)$r['id'] . '/toggle', (int)$r['is_active'] ? t('ui.deactivate') : t('ui.activate'), 'ghost', ['size' => 'btn-sm']) : null) ?>
    <form method="post" action="/admin/content/sponsors" enctype="multipart/form-data" class="form grid-2"><?= csrf_field() ?>
      <?= Ui::field('name', t('ui.name'), 'text', ['required' => true, 'maxlength' => 120]) ?>
      <?= Ui::field('tier', t('content.tier'), 'select', ['required' => true, 'options' => ['title' => t('content.tier_title'), 'gold' => t('content.tier_gold'), 'partner' => t('content.tier_partner'), 'media' => t('content.tier_media')], 'no_blank' => true]) ?>
      <?= Ui::field('url', 'URL', 'url', ['maxlength' => 255]) ?>
      <?= Ui::field('logo', t('team.logo'), 'file', ['accept' => 'image/png,image/jpeg']) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('ui.add')) ?></button>
    </form>
  </section>
</div>
<section class="card">
  <h2><?= e(t('content.pages')) ?></h2>
  <form method="post" action="/admin/content/pages" class="form"><?= csrf_field() ?>
    <div class="grid-2">
      <?= Ui::field('site_tagline_ms', t('content.tagline_ms'), 'text', ['value' => (string)($settings['site_tagline_ms'] ?? ''), 'maxlength' => 120]) ?>
      <?= Ui::field('site_tagline_en', t('content.tagline_en'), 'text', ['value' => (string)($settings['site_tagline_en'] ?? ''), 'maxlength' => 120]) ?>
      <?= Ui::field('contact_email', t('ui.email'), 'email', ['value' => (string)($settings['contact_email'] ?? ''), 'maxlength' => 190]) ?>
      <?= Ui::field('contact_phone', t('ui.phone'), 'text', ['value' => (string)($settings['contact_phone'] ?? ''), 'maxlength' => 40]) ?>
    </div>
    <?= Ui::field('bank_details', t('content.bank_details'), 'textarea', ['value' => (string)($settings['bank_details'] ?? ''), 'rows' => 3, 'maxlength' => 2000]) ?>
    <?php foreach ($pages as $p): ?>
      <details><summary><b><?= e(t('nav.' . $p)) ?></b></summary><div class="grid-2">
        <?= Ui::field($p . '_ms', 'Bahasa Melayu', 'textarea', ['value' => (string)($settings[$p . '_ms'] ?? ''), 'rows' => 8, 'maxlength' => 20000]) ?>
        <?= Ui::field($p . '_en', 'English', 'textarea', ['value' => (string)($settings[$p . '_en'] ?? ''), 'rows' => 8, 'maxlength' => 20000]) ?>
      </div></details>
    <?php endforeach; ?>
    <button class="btn btn-primary" type="submit"><?= e(t('ui.save')) ?></button>
  </form>
</section>
