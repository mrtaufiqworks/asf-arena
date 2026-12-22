<?php
use App\Core\Config;
use App\Services\NotificationService;
use App\Services\PermissionService;
$user = current_user();
$flash = take_flash();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$role = $user['role'] ?? 'public';
$unread = $user ? NotificationService::unreadCount((int)$user['id']) : 0;
$can = fn(string $p) => $user && PermissionService::has($user, $p);
$menus = [];
if ($role === 'captain' && !\App\Services\TeamService::forCaptain((int)$user['id'])) {
    // Before a team exists only the dashboard and team registration make sense.
    $menus = [[t('nav.overview'), [['/captain', 'home', t('nav.dashboard')], ['/captain/team/register', 'plus', t('nav.register_team')]]]];
} elseif ($role === 'captain') {
    $menus = [
        [t('nav.overview'), [['/captain', 'home', t('nav.dashboard')], ['/captain/team', 'shield', t('nav.my_team')], ['/captain/payments', 'wallet', t('nav.payments')], ['/captain/squad', 'users', t('nav.squad')], ['/captain/attendance', 'qr', t('nav.attendance')], ['/captain/matches', 'calendar', t('nav.matches')], ['/captain/discipline', 'card', t('nav.discipline')], ['/captain/reports', 'download', t('nav.reports')]]],
    ];
} elseif ($role === 'marshal') {
    $menus = [[t('nav.operations'), [['/marshal', 'whistle', t('nav.my_matches')], ['/marshal/checkin', 'qr', t('nav.checkin')], ['/marshal/incidents', 'alert', t('nav.incidents')]]]];
} elseif (in_array($role, ['admin', 'super_admin'], true)) {
    $ops = [['/admin', 'home', t('nav.dashboard')]];
    if ($can('edition.manage')) { $ops[] = ['/admin/editions', 'flag', t('nav.editions')]; }
    if ($can('captain.approve')) { $ops[] = ['/admin/captains', 'user', t('nav.captains')]; }
    if ($can('team.manage')) { $ops[] = ['/admin/teams', 'shield', t('nav.teams')]; }
    if ($can('player.verify')) { $ops[] = ['/admin/players', 'users', t('nav.players')]; $ops[] = ['/admin/amendments', 'edit', t('nav.amendments')]; }
    if ($can('payment.verify')) { $ops[] = ['/admin/payments', 'wallet', t('nav.payments')]; }
    $comp = [];
    if ($can('match.schedule')) { $comp[] = ['/admin/competition', 'bracket', t('nav.competition')]; }
    if ($can('match.schedule') || $can('match.assign')) { $comp[] = ['/admin/matches', 'calendar', t('nav.matches')]; }
    if ($can('match.operate')) { $comp[] = ['/marshal', 'whistle', t('nav.match_console')]; }
    if ($can('checkin.operate')) { $comp[] = ['/marshal/checkin', 'qr', t('nav.checkin')]; }
    if ($can('discipline.manage')) { $comp[] = ['/admin/discipline', 'card', t('nav.discipline')]; }
    if ($can('award.manage')) { $comp[] = ['/admin/awards', 'trophy', t('nav.awards')]; }
    $adm = [];
    if ($can('content.manage')) { $adm[] = ['/admin/content', 'megaphone', t('nav.content')]; }
    if ($can('report.view')) { $adm[] = ['/admin/reports', 'download', t('nav.reports')]; }
    if ($can('privacy.manage')) { $adm[] = ['/admin/privacy', 'lock', t('nav.privacy')]; }
    if ($can('school.manage') || $can('venue.manage')) { $adm[] = ['/admin/directory', 'pin', t('nav.directory')]; }
    if ($can('system.users')) { $adm[] = ['/admin/users', 'key', t('nav.users')]; }
    if ($can('system.settings') || $can('system.health') || $can('system.audit')) { $adm[] = ['/admin/system', 'settings', t('nav.system')]; }
    $menus = [[t('nav.registration'), $ops], [t('nav.tournament'), $comp], [t('nav.administration'), $adm]];
}
?><!doctype html>
<html lang="<?= e(locale() === 'en' ? 'en' : 'ms-MY') ?>" data-theme="auto">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0A3AA8">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>ASF ARENA</title>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="/theme.css?v=<?= e(substr(md5((string)setting('theme_primary', '') . (string)setting('theme_accent', '')), 0, 8)) ?>">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= asset('js/' . $s) ?>" defer></script><?php endforeach; ?>
</head>
<body class="app role-<?= e($role) ?><?= !empty($bodyClass) ? ' ' . e($bodyClass) : '' ?>" data-push-key="<?= e((string)\App\Core\Env::get('VAPID_PUBLIC_KEY', '')) ?>">
<div class="splash" aria-hidden="true"><div class="splash-mark"><img src="/assets/img/favicon.svg" alt="" width="84" height="84"><b>ASF ARENA</b></div></div>
<a class="skip" href="#main"><?= e(t('ui.skip')) ?></a>
<aside class="sidebar" id="sidebar" aria-label="<?= e(t('ui.main_nav')) ?>">
  <a class="brand" href="/"><span class="brand-mark">ASF</span><span class="brand-text"><b>ASF ARENA</b><small><?= e(t('role.' . $role)) ?></small></span></a>
  <?php foreach ($menus as [$heading, $items]): if (!$items) { continue; } ?>
    <div class="side-group"><span class="side-head"><?= e($heading) ?></span>
    <?php foreach ($items as [$href, $ic, $label]): $active = $href === $path || ($href !== '/admin' && $href !== '/captain' && $href !== '/marshal' && str_starts_with($path, $href)); ?>
      <a href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
    <?php endforeach; ?></div>
  <?php endforeach; ?>
  <div class="side-group side-foot"><a href="/" target="_blank" rel="noopener"><?= icon('globe') ?><span><?= e(t('nav.public_portal')) ?></span></a></div>
</aside>
<div class="app-main">
  <header class="topbar">
    <button class="icon-btn nav-toggle" type="button" data-sidebar-toggle aria-controls="sidebar" aria-expanded="false" title="<?= e(t('ui.menu')) ?>"><?= icon('menu') ?></button>
    <?php if (!Config::isProduction()): ?><span class="env-badge" title="<?= e(t('ui.env_testing_hint')) ?>"><?= e(strtoupper(Config::env())) ?></span><?php endif; ?>
    <span class="topbar-title"><?= e($title ?? '') ?></span>
    <div class="head-tools">
      <a class="icon-btn" href="?lang=<?= locale() === 'en' ? 'ms' : 'en' ?>" title="<?= e(t('ui.language')) ?>"><?= icon('globe') ?><span class="lang-code"><?= locale() === 'en' ? 'BM' : 'EN' ?></span></a>
      <button class="icon-btn" type="button" data-theme-toggle title="<?= e(t('ui.theme')) ?>"><?= icon('moon', 'only-light') ?><?= icon('sun', 'only-dark') ?></button>
      <a class="icon-btn bell" href="/notifications" title="<?= e(t('nav.notifications')) ?>"><?= icon('bell') ?><?php if ($unread): ?><span class="dot" data-unread><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
      <details class="user-menu">
        <summary class="icon-btn"><?= icon('user') ?><span class="hide-sm"><?= e(mb_strimwidth((string)($user['display_name'] ?? ''), 0, 18, '…')) ?></span></summary>
        <div class="more-menu right">
          <a href="/account"><?= icon('settings') ?><?= e(t('nav.account')) ?></a>
          <a href="/account/sessions"><?= icon('lock') ?><?= e(t('nav.sessions')) ?></a>
          <form method="post" action="/logout"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?><?= e(t('nav.logout')) ?></button></form>
        </div>
      </details>
    </div>
  </header>
  <main id="main" class="content">
    <?php foreach ($flash as $type => $msg): ?><div class="toast toast-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<div class="sidebar-scrim" data-sidebar-close></div>
<dialog class="modal" id="confirm-dialog"><form method="dialog" class="modal-body"><p data-confirm-text></p><div class="field" data-reason-wrap hidden><label for="confirm-reason" data-reason-label></label><textarea id="confirm-reason" rows="3" maxlength="500"></textarea></div><div class="modal-actions"><button value="cancel" class="btn btn-ghost"><?= e(t('ui.cancel')) ?></button><button value="ok" class="btn btn-primary" data-confirm-ok><?= e(t('ui.confirm')) ?></button></div></form></dialog>
</body>
</html>
