<?php
use App\Services\EditionService;
$user = current_user();
$flash = take_flash();
$editions = [];
$current = null;
try {
    $editions = EditionService::published();
    $current = EditionService::current();
} catch (\Throwable) {
}
$logo = (string)setting('logo_path', '');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$nav = [
    '/live' => ['nav.live', 'live'], '/matches' => ['nav.matches', 'calendar'], '/standings' => ['nav.standings', 'list'],
    '/bracket' => ['nav.bracket', 'bracket'], '/teams' => ['nav.teams', 'shield'], '/stats' => ['nav.stats', 'chart'], '/awards' => ['nav.awards', 'trophy'],
];
$more = ['/about' => 'nav.about', '/tournament' => 'nav.tournament', '/announcements' => 'nav.announcements', '/top-scorers' => 'nav.top_scorers', '/hall-of-fame' => 'nav.hall_of_fame', '/editions' => 'nav.past_editions', '/rules' => 'nav.rules', '/faq' => 'nav.faq', '/contact' => 'nav.contact', '/certificates' => 'nav.certificates'];
$home = $user ? match ($user['role']) { 'captain' => '/captain', 'marshal' => '/marshal', default => '/admin' } : null;
?><!doctype html>
<html lang="<?= e(locale() === 'en' ? 'en' : 'ms-MY') ?>" data-theme="auto">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0A3AA8">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>ASF ARENA</title>
<link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="stylesheet" href="/theme.css?v=<?= e(substr(md5((string)setting('theme_primary', '') . (string)setting('theme_accent', '')), 0, 8)) ?>">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= asset('js/' . $s) ?>" defer></script><?php endforeach; ?>
</head>
<body class="public<?= !empty($bodyClass) ? ' ' . e($bodyClass) : '' ?>">
<div class="splash" aria-hidden="true"><div class="splash-mark"><img src="/assets/img/favicon.svg" alt="" width="72" height="72"><b>ASF ARENA</b></div></div>
<a class="skip" href="#main"><?= e(t('ui.skip')) ?></a>

<div class="utility">
  <div class="wrap utility-row">
    <span class="utility-tag"><?= e((string)setting(locale() === 'en' ? 'site_tagline_en' : 'site_tagline_ms', 'ALL STARS FIESTA')) ?></span>
    <div class="utility-tools">
      <?php if ($editions): ?>
      <form method="get" action="<?= e($path) ?>" class="edition-select">
        <label class="sr" for="edsel"><?= e(t('ui.edition')) ?></label>
        <select id="edsel" name="edition" data-autosubmit>
          <?php foreach ($editions as $ed): ?><option value="<?= (int)$ed['year'] ?>"<?= $current && (int)$current['id'] === (int)$ed['id'] ? ' selected' : '' ?>><?= e($ed['name']) ?></option><?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
      <a class="utility-link" href="?lang=<?= locale() === 'en' ? 'ms' : 'en' ?>" title="<?= e(t('ui.language')) ?>"><?= icon('globe') ?><span><?= locale() === 'en' ? 'BM' : 'EN' ?></span></a>
      <button class="utility-link" type="button" data-theme-toggle title="<?= e(t('ui.theme')) ?>"><?= icon('moon', 'only-light') ?><?= icon('sun', 'only-dark') ?></button>
      <span class="utility-sep" aria-hidden="true"></span>
      <?php if ($user): ?>
        <a class="utility-link strong" href="<?= e($home) ?>"><?= icon('user') ?><span><?= e(t('nav.dashboard')) ?></span></a>
      <?php else: ?>
        <!--<a class="utility-link strong" href="/login"><?= e(t('nav.login')) ?></a>-->
        <!--<a class="utility-link strong hide-xs" href="/signup"><?= e(t('auth.signup')) ?></a>-->
      <?php endif; ?>
    </div>
  </div>
</div>

<header class="site-head">
  <div class="wrap head-row">
    <a class="brand" href="/" aria-label="ASF ARENA">
      <?php if ($logo && preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $logo)): ?><img class="brand-crest" src="<?= e($logo) ?>" alt="" width="52" height="52"><?php else: ?><img class="brand-crest" src="/assets/img/favicon.svg" alt="" width="52" height="52"><?php endif; ?>
      <span class="brand-text"><b>ASF ARENA</b><small><?= e($current['name'] ?? 'ALL STARS FIESTA') ?></small></span>
    </a>
    <nav class="main-nav" id="main-nav" aria-label="<?= e(t('ui.main_nav')) ?>">
      <?php foreach ($nav as $href => [$k, $ic]): ?>
        <a href="<?= e($href) ?>"<?= str_starts_with($path, $href) ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e(t($k)) ?></span></a>
      <?php endforeach; ?>
      <details class="more">
        <summary><?= icon('menu') ?><span><?= e(t('nav.more')) ?></span></summary>
        <div class="more-menu"><?php foreach ($more as $href => $k): ?><a href="<?= e($href) ?>"><?= e(t($k)) ?></a><?php endforeach; ?></div>
      </details>
    </nav>
    <!--<a class="btn btn-accent btn-sm head-cta" href="/register-team"><?= e(t('nav.register_team')) ?></a>-->
    <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-controls="main-nav" aria-expanded="false" title="<?= e(t('ui.menu')) ?>"><?= icon('menu') ?></button>
  </div>
</header>

<main id="main" class="wrap">
<?php foreach ($flash as $type => $msg): ?><div class="toast toast-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
<?= $content ?>
</main>

<footer class="site-foot">
  <?php $sponsors = []; try { $sponsors = \App\Core\DB::connection()->all('SELECT * FROM sponsors WHERE is_active = 1 AND (edition_id IS NULL OR edition_id = :e) ORDER BY sort_order', ['e' => $current['id'] ?? 0]); } catch (\Throwable) {} ?>
  <?php if ($sponsors): ?>
  <section class="sponsors" aria-label="<?= e(t('ui.sponsors')) ?>">
    <div class="wrap">
      <h2><?= e(t('ui.sponsors')) ?></h2>
      <div class="sponsor-row"><?php foreach ($sponsors as $s): ?>
        <a class="sponsor tier-<?= e($s['tier']) ?>" href="<?= e($s['url'] ?: '#') ?>" rel="noopener nofollow" target="_blank"><?php if ($s['logo_path']): ?><img src="<?= e($s['logo_path']) ?>" alt="<?= e($s['name']) ?>" loading="lazy"><?php else: ?><span><?= e($s['name']) ?></span><?php endif; ?></a>
      <?php endforeach; ?></div>
    </div>
  </section>
  <?php endif; ?>
  <div class="wrap foot-grid">
    <div class="foot-brand">
      <img src="/assets/img/favicon.svg" alt="" width="56" height="56">
      <p><b>ASF ARENA</b><br><?= e((string)setting(locale() === 'en' ? 'site_tagline_en' : 'site_tagline_ms', 'ALL STARS FIESTA')) ?></p>
    </div>
    <nav class="foot-col" aria-label="<?= e(t('nav.tournament')) ?>">
      <h3><?= e(t('nav.tournament')) ?></h3>
      <a href="/matches"><?= e(t('nav.matches')) ?></a><a href="/standings"><?= e(t('nav.standings')) ?></a><a href="/bracket"><?= e(t('nav.bracket')) ?></a><a href="/top-scorers"><?= e(t('nav.top_scorers')) ?></a><a href="/awards"><?= e(t('nav.awards')) ?></a>
    </nav>
    <nav class="foot-col" aria-label="<?= e(t('nav.about')) ?>">
      <h3><?= e(t('nav.about')) ?></h3>
      <a href="/about"><?= e(t('nav.about')) ?></a><a href="/rules"><?= e(t('nav.rules')) ?></a><a href="/faq"><?= e(t('nav.faq')) ?></a><a href="/hall-of-fame"><?= e(t('nav.hall_of_fame')) ?></a><a href="/editions"><?= e(t('nav.past_editions')) ?></a>
    </nav>
    <nav class="foot-col" aria-label="<?= e(t('nav.contact')) ?>">
      <h3><?= e(t('nav.contact')) ?></h3>
      <a href="/register-team"><?= e(t('nav.register_team')) ?></a><!--<a href="/certificates"><?= e(t('nav.certificates')) ?></a>--><a href="/contact"><?= e(t('nav.contact')) ?></a><!--<a href="/login"><?= e(t('nav.login')) ?></a>-->
    </nav>
  </div>
  <div class="foot-legal">
    <div class="wrap foot-row">
      <span>© <?= gmdate('Y') ?> ALL STARS FIESTA · ASF ARENA</span>
      <nav><a href="/privacy"><?= e(t('nav.privacy')) ?></a><a href="/terms"><?= e(t('nav.terms')) ?></a><!--<a href="/privacy-request"><?= e(t('nav.data_request')) ?></a>--></nav>
    </div>
  </div>
</footer>
<dialog class="modal" id="confirm-dialog"><form method="dialog" class="modal-body"><p data-confirm-text></p><div class="field" data-reason-wrap hidden><label for="confirm-reason" data-reason-label></label><textarea id="confirm-reason" rows="3" maxlength="500"></textarea></div><div class="modal-actions"><button value="cancel" class="btn btn-ghost"><?= e(t('ui.cancel')) ?></button><button value="ok" class="btn btn-primary" data-confirm-ok><?= e(t('ui.confirm')) ?></button></div></form></dialog>
</body>
</html>
