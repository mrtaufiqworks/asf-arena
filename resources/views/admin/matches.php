<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.matches')) ?>
<form class="filters" method="get" action="/admin/matches">
  <select name="status" data-autosubmit aria-label="<?= e(t('ui.status')) ?>"><?php foreach (['' => t('ui.all'), 'live' => t('filter.live'), 'attention' => t('admin.attention'), 'unscheduled' => t('admin.unscheduled')] as $k => $v): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <select name="cat" data-autosubmit aria-label="<?= e(t('ui.category')) ?>"><option value=""><?= e(t('ui.all_categories')) ?></option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$cat === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
</form>
<details class="card"><summary><b><?= icon('calendar') ?><?= e(t('comp.auto_schedule')) ?></b></summary>
  <form method="post" action="/admin/matches/auto-schedule" class="form grid-3"><?= csrf_field() ?>
    <?= Ui::field('start_at', t('comp.start_at'), 'datetime-local', ['required' => true]) ?>
    <?= Ui::field('slot_minutes', t('comp.slot_minutes'), 'number', ['required' => true, 'value' => '45', 'min' => 20, 'max' => 180]) ?>
    <div class="field"><span class="label"><?= e(t('comp.fields')) ?></span><?php foreach ($fields as $fid => $label): ?><label class="check"><input type="checkbox" name="field_ids[]" value="<?= (int)$fid ?>" checked> <?= e($label) ?></label><?php endforeach; ?></div>
    <p class="small muted wide"><?= e(t('comp.auto_schedule_help')) ?></p>
    <button class="btn btn-primary" type="submit"><?= e(t('comp.schedule_now')) ?></button>
  </form>
</details>
<section class="card">
<?= Ui::table(['no' => '#', 'teams' => t('ui.match'), 'when' => t('comp.schedule'), 'marshal' => t('role.marshal'), 'status' => t('ui.status'), 'act' => ''], $rows, function ($m, $k) use ($assign, $fields, $marshals) {
    return match ($k) {
        'no' => (int)$m['match_no'] . '<small class="d-block muted">' . e($m['cat_code']) . ' · ' . e(t('stage.' . $m['stage'])) . ($m['division'] ? ' ' . e(strtoupper($m['division'])) : '') . ($m['group_code'] ? ' ' . e($m['group_code']) : '') . '</small>',
        'teams' => e($m['home_name'] ?? $m['home_source'] ?? '—') . ' <b>' . (in_array($m['status'], ['scheduled', 'preparation', 'awaiting_lineup', 'ready'], true) ? 'v' : (int)$m['home_score'] . '–' . (int)$m['away_score']) . '</b> ' . e($m['away_name'] ?? $m['away_source'] ?? '—'),
        'when' => '<form method="post" action="/admin/matches/' . (int)$m['id'] . '/schedule" class="form inline">' . csrf_field() . '<input type="datetime-local" name="scheduled_at" value="' . e(kl_input($m['scheduled_at'])) . '" required aria-label="time"><select name="field_id" aria-label="field"><option value="">—</option>' . implode('', array_map(fn($id, $l) => '<option value="' . (int)$id . '"' . ((int)$m['field_id'] === (int)$id ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($fields), $fields)) . '</select><button class="btn btn-sm btn-ghost" title="' . e(t('ui.save')) . '">' . icon('check') . '</button></form>',
        'marshal' => e(implode(', ', $assign[$m['id']] ?? [])) . '<form method="post" action="/admin/matches/' . (int)$m['id'] . '/marshal" class="form inline">' . csrf_field() . '<select name="user_id" aria-label="marshal" required><option value="">+</option>' . implode('', array_map(fn($id, $n) => '<option value="' . (int)$id . '">' . e($n) . '</option>', array_keys($marshals), $marshals)) . '</select><button class="btn btn-sm btn-ghost">' . icon('plus') . '</button></form>',
        'status' => status_badge($m['status']),
        'act' => '<a class="btn btn-sm btn-secondary" href="/admin/matches/' . (int)$m['id'] . '">' . e(t('ui.manage')) . '</a>',
        default => null,
    };
}, t('matches.none')) ?>
</section>
