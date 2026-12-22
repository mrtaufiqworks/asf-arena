<?php use App\Helpers\Ui;
$locked = in_array($team['squad_status'], ['locked', 'approved'], true);
$actions = ($canAdd ? '<a class="btn btn-primary" href="/captain/players/new">' . icon('plus') . '<span>' . e(t('player.add')) . '</span></a>' : '')
    . (!$locked && $finalOpen && !$issues ? Ui::action('/captain/squad/confirm', t('squad.confirm'), 'gold', ['confirm' => t('squad.confirm_prompt'), 'icon' => 'check']) : '');
?>
<?= Ui::pageHead(t('nav.squad'), t('squad.status') . ': ' . t('status.' . $team['squad_status']), $actions) ?>
<div class="kpi-row compact">
  <?= Ui::kpi(t('squad.approved'), count(array_filter($roster, fn($r) => $r['status'] === 'approved')) . ' / ' . $rules['squad_max'], 'users') ?>
  <?= Ui::kpi(t('squad.min'), (string)$rules['squad_min'], 'check') ?>
  <?= Ui::kpi(t('squad.imports'), count(array_filter($roster, fn($r) => $r['classification'] === 'import')) . ' / ' . $rules['import_max'], 'globe') ?>
</div>
<?php if ($issues && !$locked): ?><div class="card attention"><ul class="issues"><?php foreach ($issues as $i): ?><li><?= icon('alert') ?><?= e(t($i)) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($newInvite): ?><div class="card invite-new"><h3><?= e(t('invite.link_once')) ?></h3><div class="copy-row"><input type="text" readonly value="<?= e($newInvite) ?>" aria-label="<?= e(t('invite.link')) ?>"><button class="btn btn-secondary" type="button" data-copy><?= icon('copy') ?><span><?= e(t('ui.copy')) ?></span></button></div><p class="small muted"><?= e(t('invite.link_help')) ?></p></div><?php endif; ?>

<section class="card">
<?= Ui::table(['jersey' => '#', 'name' => t('ui.name'), 'class' => t('player.type'), 'status' => t('ui.status'), 'elig' => t('player.eligibility'), 'act' => ''], $roster, function ($r, $k) use ($locked, $playerOpen) {
    return match ($k) {
        'jersey' => '<span class="num">' . (int)$r['jersey_home'] . '</span><small class="muted">/' . (int)$r['jersey_away'] . '</small>',
        'name' => '<a href="/captain/players/' . (int)$r['id'] . '">' . e($r['full_name']) . '</a>' . ($r['designation'] === 'captain' ? ' <abbr title="Captain">C</abbr>' : '') . ($r['rejection_reason'] && in_array($r['status'], ['rejected'], true) ? '<small class="d-block bad">' . e($r['rejection_reason']) . '</small>' : ''),
        'class' => e(t('class.' . $r['classification'])),
        'status' => status_badge($r['status']) . ($r['sync_status'] !== 'synced' && $r['status'] !== 'draft' ? ' <span class="badge badge-warn" title="' . e(t('player.processing_hint')) . '">' . e(t('player.processing')) . '</span>' : ''),
        'elig' => status_badge($r['eligibility_status']) . (($reasons = json_decode((string)$r['eligibility_reasons'], true)) ? '<small class="d-block muted">' . e(implode(' · ', array_map('t', $reasons))) . '</small>' : ''),
        'act' => (in_array($r['status'], ['rejected', 'draft'], true) ? '<a class="btn btn-sm btn-secondary" href="/captain/players/' . (int)$r['id'] . '/edit">' . e($r['status'] === 'draft' ? t('player.complete') : t('player.correct')) . '</a> ' : '')
            . (!$locked && $playerOpen && $r['designation'] !== 'captain' ? Ui::action('/captain/players/' . (int)$r['id'] . '/remove', t('ui.remove'), 'ghost', ['size' => 'btn-sm', 'confirm' => t('player.remove_confirm'), 'reason' => true]) : ''),
        default => null,
    };
}, t('squad.empty')) ?>
</section>

<div class="two-col">
  <section class="card">
    <h2><?= e(t('invite.title')) ?></h2>
    <p class="small muted"><?= e(t('invite.help')) ?></p>
    <?php if ($canAdd): ?>
    <form method="post" action="/captain/invitations" class="form inline"><?= csrf_field() ?><input name="label" maxlength="80" placeholder="<?= e(t('invite.label')) ?>" aria-label="<?= e(t('invite.label')) ?>"><button class="btn btn-secondary" type="submit"><?= icon('link') ?><span><?= e(t('invite.create')) ?></span></button></form>
    <?php endif; ?>
    <?= Ui::table(['label' => t('invite.label'), 'expires_at' => t('invite.expires'), 'state' => t('ui.status'), 'act' => ''], $invites, function ($r, $k) {
        $state = $r['used_at'] ? 'used' : ($r['revoked_at'] ? 'revoked' : ($r['expires_at'] < now_utc() ? 'expired' : 'open'));
        return match ($k) {
            'expires_at' => e(kl($r['expires_at'], 'd M H:i')),
            'state' => '<span class="badge badge-' . ($state === 'open' ? 'info' : 'muted') . '">' . e(t('invite.' . $state)) . '</span>',
            'act' => $state === 'open' ? Ui::action('/captain/invitations/' . (int)$r['id'] . '/revoke', t('invite.revoke'), 'ghost', ['size' => 'btn-sm']) : '',
            default => null,
        };
    }, t('invite.none')) ?>
  </section>
  <section class="card">
    <h2><?= e(t('amend.title')) ?></h2>
    <?php if ($locked): ?>
    <form method="post" action="/captain/amendments" class="form" data-amend-form><?= csrf_field() ?>
      <?= Ui::field('type', t('amend.type'), 'select', ['required' => true, 'options' => ['jersey' => t('amend.jersey'), 'position' => t('amend.position'), 'contact' => t('amend.contact'), 'remove_player' => t('amend.remove_player'), 'add_player' => t('amend.add_player')], 'no_blank' => true]) ?>
      <?= Ui::field('registration_id', t('ui.player'), 'select', ['options' => array_column(array_map(fn($r) => ['id' => $r['id'], 'l' => '#' . $r['jersey_home'] . ' ' . $r['full_name']], array_filter($roster, fn($r) => $r['status'] === 'approved')), 'l', 'id')]) ?>
      <div class="grid-2" data-amend="jersey"><?= Ui::field('home', t('player.jersey_home'), 'number', ['min' => 0, 'max' => 99]) ?><?= Ui::field('away', t('player.jersey_away'), 'number', ['min' => 0, 'max' => 99]) ?></div>
      <div class="grid-2" data-amend="position"><?= Ui::field('primary', t('player.position_primary'), 'select', ['options' => ['GK' => 'GK', 'DF' => 'DF', 'MF' => 'MF', 'FW' => 'FW']]) ?><?= Ui::field('secondary', t('player.position_secondary'), 'select', ['options' => ['GK' => 'GK', 'DF' => 'DF', 'MF' => 'MF', 'FW' => 'FW']]) ?></div>
      <div class="grid-2" data-amend="contact"><?= Ui::field('phone', t('ui.phone'), 'tel', ['data-format' => 'phone', 'maxlength' => 16]) ?><?= Ui::field('email', t('ui.email'), 'email', ['maxlength' => 190]) ?><?= Ui::field('emergency_name', t('player.emergency_name'), 'text', ['maxlength' => 150]) ?><?= Ui::field('emergency_phone', t('player.emergency_phone'), 'tel', ['data-format' => 'phone', 'maxlength' => 16]) ?></div>
      <?= Ui::field('reason', t('ui.reason'), 'textarea', ['required' => true, 'maxlength' => 255, 'rows' => 2]) ?>
      <button class="btn btn-secondary" type="submit"><?= e(t('amend.request')) ?></button>
    </form>
    <?php else: ?><p class="muted small"><?= e(t('amend.after_lock')) ?></p><?php endif; ?>
    <?= Ui::table(['created_at' => t('ui.date'), 'atype' => t('amend.type'), 'status' => t('ui.status')], $amendments, fn($r, $k) => match ($k) { 'created_at' => e(kl($r['created_at'], 'd M')), 'atype' => e(t('amend.' . $r['atype'])), 'status' => status_badge($r['status']) . ($r['decision_note'] ? '<small class="d-block muted">' . e($r['decision_note']) . '</small>' : ''), default => null }, t('amend.none')) ?>
  </section>
</div>
