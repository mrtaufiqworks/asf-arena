<?php if (!empty($cats)): $base = strtok($_SERVER['REQUEST_URI'] ?? '/', '?'); ?>
<nav class="tabs" aria-label="<?= e(t('ui.category')) ?>">
<?php foreach ($cats as $c): ?><a href="<?= e($base . '?cat=' . rawurlencode($c['code']) . (!empty($extraQuery) ? '&' . $extraQuery : '')) ?>"<?= !empty($cat) && (int)$cat['id'] === (int)$c['id'] ? ' class="active" aria-current="page"' : '' ?>><?= e($c['name']) ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>
