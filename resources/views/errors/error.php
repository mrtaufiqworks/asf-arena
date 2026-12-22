<?php
$code = (int)$status;
$hint = t($code === 404 ? 'error.hint_404' : ($code === 403 ? 'error.hint_403' : 'error.hint_generic'));
$ico = $code === 404 ? 'search' : ($code === 403 || $code === 401 ? 'lock' : 'alert');
?>
<section class="error-page" aria-labelledby="err-title">
  <div class="error-card">
    <div class="error-band">
      <span class="error-icon"><?= icon($ico) ?></span>
      <p class="error-code" aria-hidden="true"><?= $code ?></p>
    </div>
    <div class="error-body">
      <h1 id="err-title"><?= e($message) ?></h1>
      <p class="error-hint"><?= e($hint) ?></p>
      <div class="error-actions">
        <a class="btn btn-primary" href="/"><?= icon('home') ?><span><?= e(t('ui.home')) ?></span></a>
        <a class="btn btn-ghost" href="/" data-back><?= e(t('ui.back')) ?></a>
      </div>
    </div>
  </div>
</section>
