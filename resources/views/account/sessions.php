<?php use App\Helpers\Ui; ?>
<?= Ui::pageHead(t('nav.sessions'), null, Ui::action('/account/sessions/revoke', t('account.revoke_others'), 'secondary', ['confirm' => t('account.revoke_confirm'), 'icon' => 'logout'])) ?>
<?= Ui::table(['ua' => t('account.device'), 'created' => t('account.signed_in'), 'last' => t('account.last_active')], $rows, function ($r, $k) use ($current) {
    return match ($k) {
        'ua' => e(mb_strimwidth((string)$r['user_agent'], 0, 80, '…')) . ($r['id'] === $current ? ' ' . status_badge('active') : ''),
        'created' => e(kl(gmdate('Y-m-d H:i:s', (int)$r['created_at']))),
        'last' => e(kl(gmdate('Y-m-d H:i:s', (int)$r['last_activity']))),
        default => null,
    };
}) ?>
