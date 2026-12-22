<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Small server-rendered UI components (escaped by construction). Keeps views
 * concise and consistent. No inline styles (strict CSP).
 */
final class Ui
{
    public static function pageHead(string $title, ?string $subtitle = null, string $actions = ''): string
    {
        return '<header class="page-head"><div><h1>' . e($title) . '</h1>' . ($subtitle ? '<p class="muted">' . e($subtitle) . '</p>' : '') . '</div>' . ($actions ? '<div class="page-actions">' . $actions . '</div>' : '') . '</header>';
    }

    public static function kpi(string $label, string|int $value, string $icon = 'chart', ?string $href = null, string $tone = ''): string
    {
        $inner = '<span class="kpi-icon">' . icon($icon) . '</span><span class="kpi-value">' . e((string)$value) . '</span><span class="kpi-label">' . e($label) . '</span>';
        return $href ? '<a class="kpi ' . e($tone) . '" href="' . e($href) . '">' . $inner . '</a>' : '<div class="kpi ' . e($tone) . '">' . $inner . '</div>';
    }

    /**
     * @param array<string,string> $columns key => label
     * @param callable|null $cell fn(array $row, string $key): string (HTML, must escape)
     */
    public static function table(array $columns, array $rows, ?callable $cell = null, string $empty = '', string $class = ''): string
    {
        if (!$rows) {
            return self::empty($empty ?: t('ui.empty'));
        }
        $h = '<div class="table-wrap"><table class="table ' . e($class) . '"><thead><tr>';
        foreach ($columns as $label) {
            $h .= '<th scope="col">' . e($label) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($columns as $k => $label) {
                $v = $cell ? $cell($r, $k) : null;
                $h .= '<td data-label="' . e($label) . '">' . ($v ?? e((string)($r[$k] ?? ''))) . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table></div>';
    }

    public static function empty(string $text, string $icon = 'inbox'): string
    {
        return '<div class="empty">' . icon($icon) . '<p>' . e($text) . '</p></div>';
    }

    /** POST button form with CSRF and optional confirmation + reason field. */
    public static function action(string $url, string $label, string $variant = 'secondary', array $opts = []): string
    {
        $confirm = $opts['confirm'] ?? null;
        $reason = $opts['reason'] ?? false;
        $fields = '';
        foreach ($opts['fields'] ?? [] as $k => $v) {
            $fields .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
        }
        $attrs = $confirm ? ' data-confirm="' . e($confirm) . '"' : '';
        if ($reason) {
            $attrs .= ' data-reason="' . e(is_string($reason) ? $reason : t('ui.reason')) . '"';
        }
        $icon = isset($opts['icon']) ? icon($opts['icon']) : '';
        return '<form method="post" action="' . e($url) . '" class="inline-form"' . $attrs . '>' . csrf_field() . $fields . '<button type="submit" class="btn btn-' . e($variant) . ' ' . e($opts['size'] ?? '') . '">' . $icon . '<span>' . e($label) . '</span></button></form>';
    }

    public static function field(string $name, string $label, string $type = 'text', array $o = []): string
    {
        $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
        $value = array_key_exists('value', $o) ? (string)$o['value'] : old($name);
        $req = !empty($o['required']) ? ' required' : '';
        $extra = '';
        foreach (['placeholder', 'pattern', 'inputmode', 'autocomplete', 'maxlength', 'min', 'max', 'step', 'accept', 'data-format', 'minlength'] as $a) {
            if (isset($o[$a])) {
                $extra .= ' ' . $a . '="' . e((string)$o[$a]) . '"';
            }
        }
        if (!empty($o['multiple'])) {
            $extra .= ' multiple';
        }
        if (!empty($o['readonly'])) {
            $extra .= ' readonly';
        }
        if (!empty($o['autofocus'])) {
            $extra .= ' autofocus';
        }
        $help = isset($o['help']) ? '<small class="help">' . e($o['help']) . '</small>' : '';
        $cls = 'field' . (!empty($o['wide']) ? ' wide' : '') . (!empty(\App\Core\Ctx::$v['ASF_ERRORS'][$name]) ? ' has-error' : '');
        $lbl = '<label for="' . $id . '">' . e($label) . (!empty($o['required']) ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>';
        switch ($type) {
            case 'textarea':
                $input = '<textarea id="' . $id . '" name="' . e($name) . '" rows="' . (int)($o['rows'] ?? 4) . '"' . $req . $extra . '>' . e($value) . '</textarea>';
                break;
            case 'select':
                $input = '<select id="' . $id . '" name="' . e($name) . '"' . $req . $extra . '>';
                if (!array_key_exists('no_blank', $o)) {
                    $input .= '<option value="">' . e($o['blank'] ?? '—') . '</option>';
                }
                foreach ($o['options'] ?? [] as $k => $v) {
                    $input .= '<option value="' . e((string)$k) . '"' . ((string)$k === $value ? ' selected' : '') . '>' . e((string)$v) . '</option>';
                }
                $input .= '</select>';
                break;
            case 'checkbox':
                $checked = !empty($o['checked']) || $value === '1' || $value === 'on' ? ' checked' : '';
                return '<div class="field check' . (!empty(\App\Core\Ctx::$v['ASF_ERRORS'][$name]) ? ' has-error' : '') . '"><label><input type="checkbox" name="' . e($name) . '" value="1"' . $checked . $req . '> <span>' . e($label) . '</span></label>' . $help . field_error($name) . '</div>';
            default:
                $input = '<input id="' . $id . '" type="' . e($type) . '" name="' . e($name) . '"' . ($type === 'file' || $type === 'password' ? '' : ' value="' . e($value) . '"') . $req . $extra . '>';
        }
        return '<div class="' . $cls . '">' . $lbl . $input . $help . field_error($name) . '</div>';
    }

    public static function tabs(array $tabs, string $active): string
    {
        $h = '<nav class="tabs" aria-label="tabs">';
        foreach ($tabs as $key => [$label, $href]) {
            $h .= '<a href="' . e($href) . '"' . ($key === $active ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a>';
        }
        return $h . '</nav>';
    }

    public static function teamBadge(?string $name, ?string $logo, string $size = ''): string
    {
        $img = $logo && preg_match('#^/media/logos/[a-z0-9]{26}\.(jpg|png)$#', $logo)
            ? '<img src="' . e($logo) . '" alt="" loading="lazy" width="28" height="28">'
            : '<span class="crest">' . e(mb_substr((string)$name, 0, 2)) . '</span>';
        return '<span class="team-badge ' . e($size) . '">' . $img . '<span class="team-name">' . e((string)$name) . '</span></span>';
    }

    public static function matchCard(array $m): string
    {
        $live = in_array($m['status'], ['first_half', 'half_time', 'second_half', 'penalty_shootout', 'interrupted'], true);
        $done = in_array($m['status'], ['finalized', 'walkover', 'awaiting_result', 'disputed', 'full_time'], true);
        $score = ($live || $done) ? '<span class="score">' . (int)$m['home_score'] . '<i>–</i>' . (int)$m['away_score'] . '</span>' : '<span class="kick">' . e(kl($m['scheduled_at'], 'H:i')) . '</span>';
        $so = isset($m['so_home']) && $m['so_home'] !== null ? '<span class="so">(' . (int)$m['so_home'] . '–' . (int)$m['so_away'] . ' ' . e(t('match.pens')) . ')</span>' : '';
        $stage = t('stage.' . $m['stage']) . (!empty($m['division']) ? ' · ' . strtoupper($m['division']) : '') . (!empty($m['group_code']) ? ' · ' . t('ui.group') . ' ' . $m['group_code'] : '');
        return '<a class="match-card' . ($live ? ' is-live' : '') . '" href="/match/' . e($m['public_id']) . '" data-match="' . e($m['public_id']) . '">'
            . '<div class="mc-meta"><span>' . e($stage) . '</span><span>' . ($live ? '<span class="live-dot"></span>' : '') . status_badge($m['status']) . '</span></div>'
            . '<div class="mc-body">' . self::teamBadge($m['home_name'] ?? $m['home_source'] ?? '—', $m['home_logo'] ?? null) . '<div class="mc-score">' . $score . $so . '</div>' . self::teamBadge($m['away_name'] ?? $m['away_source'] ?? '—', $m['away_logo'] ?? null, 'right') . '</div>'
            . '<div class="mc-foot"><span>' . e(kl($m['scheduled_at'], 'D, d M')) . '</span><span>' . e($m['field_name'] ?? '') . '</span><span>#' . (int)$m['match_no'] . '</span></div></a>';
    }

    public static function progress(int $value, int $max, string $label = ''): string
    {
        return '<div class="progress-row"><progress value="' . max(0, $value) . '" max="' . max(1, $max) . '"></progress><span>' . e($label ?: ($value . ' / ' . $max)) . '</span></div>';
    }

    public static function dl(array $pairs): string
    {
        $h = '<dl class="dl">';
        foreach ($pairs as $k => $v) {
            $h .= '<div><dt>' . e($k) . '</dt><dd>' . $v . '</dd></div>';
        }
        return $h . '</dl>';
    }

    public static function pagination(int $page, int $total, int $per, string $base): string
    {
        $pages = (int)ceil($total / max(1, $per));
        if ($pages <= 1) {
            return '';
        }
        $sep = str_contains($base, '?') ? '&' : '?';
        $h = '<nav class="pager">';
        if ($page > 1) {
            $h .= '<a href="' . e($base . $sep . 'page=' . ($page - 1)) . '">‹</a>';
        }
        $h .= '<span>' . $page . ' / ' . $pages . '</span>';
        if ($page < $pages) {
            $h .= '<a href="' . e($base . $sep . 'page=' . ($page + 1)) . '">›</a>';
        }
        return $h . '</nav>';
    }
}
