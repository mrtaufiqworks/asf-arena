<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.certificates'), t('cert.intro')) ?>
<section class="card narrow">
<?php if ($verified): ?>
  <?php if (!$certs): echo Ui::empty(t('cert.none'), 'trophy'); endif; ?>
  <ul class="cert-list">
  <?php foreach ($certs as $c): ?><li><span><b><?= e($c['title']) ?></b><small><?= e($c['edition']) ?></small></span><a class="btn btn-sm btn-primary" href="/certificates/<?= e($c['public_id']) ?>/download"><?= icon('download') ?><span>PDF</span></a></li><?php endforeach; ?>
  </ul>
  <form method="post" action="/certificates/logout" class="inline-form"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= e(t('ui.done')) ?></button></form>
<?php elseif ($step === 'verify'): ?>
  <form method="post" action="/certificates/verify" class="form"><?= csrf_field() ?>
    <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'autocomplete' => 'off', 'value' => '']) ?>
    <?= Ui::field('code', t('cert.otp'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 6, 'autocomplete' => 'one-time-code', 'value' => '']) ?>
    <button class="btn btn-primary btn-block" type="submit"><?= e(t('ui.continue')) ?></button>
  </form>
  <p><a class="small" href="/certificates?restart=1"><?= e(t('cert.resend')) ?></a></p>
<?php else: ?>
  <form method="post" action="/certificates/request" class="form"><?= csrf_field() ?>
    <?= Ui::field('mykad', t('ui.mykad'), 'text', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'data-format' => 'mykad', 'autocomplete' => 'off', 'value' => '']) ?>
    <?= turnstile_field() ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('mail') ?><span><?= e(t('cert.send_code')) ?></span></button>
  </form>
<?php endif; ?>
</section>
