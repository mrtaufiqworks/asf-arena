<?php $flash = take_flash(); ?><!doctype html>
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
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= asset('js/' . $s) ?>" defer></script><?php endforeach; ?>
</head>
<body class="bare<?= !empty($bodyClass) ? ' ' . e($bodyClass) : '' ?>">
<main id="main" class="bare-wrap">
  <a class="brand bare-brand" href="/"><span class="brand-mark">ASF</span><span class="brand-text"><b>ASF ARENA</b><small>ALL STARS FIESTA</small></span></a>
  <div class="bare-tools">
    <a class="icon-btn" href="?lang=<?= locale() === 'en' ? 'ms' : 'en' ?>" title="<?= e(t('ui.language')) ?>"><?= icon('globe') ?><span class="lang-code"><?= locale() === 'en' ? 'BM' : 'EN' ?></span></a>
    <button class="icon-btn" type="button" data-theme-toggle title="<?= e(t('ui.theme')) ?>"><?= icon('moon', 'only-light') ?><?= icon('sun', 'only-dark') ?></button>
  </div>
  <?php foreach ($flash as $type => $msg): ?><div class="toast toast-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
  <?= $content ?>
</main>
</body>
</html>
