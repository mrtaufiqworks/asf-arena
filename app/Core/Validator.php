<?php
declare(strict_types=1);

namespace App\Core;

use App\Helpers\MyKad;
use App\Helpers\Phone;

/**
 * Centralised server-side validation. Usage:
 *   $clean = Validator::check($input, ['name' => 'required|string|max:80']);
 * Unknown keys are dropped (mass-assignment protection). Throws ValidationException.
 */
final class Validator
{
    public static function check(array $input, array $rules): array
    {
        $clean = [];
        $errors = [];
        foreach ($rules as $field => $ruleStr) {
            $rulesList = is_array($ruleStr) ? $ruleStr : explode('|', $ruleStr);
            $raw = $input[$field] ?? null;
            if (is_string($raw)) {
                $raw = trim($raw);
                // Strip control chars except newline/tab.
                $raw = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $raw) ?? '';
            }
            $nullable = in_array('nullable', $rulesList, true);
            $required = in_array('required', $rulesList, true);
            $empty = $raw === null || $raw === '' || $raw === [];
            if ($empty) {
                if ($required) {
                    $errors[$field][] = 'val.required';
                } elseif (in_array('bool', $rulesList, true) || in_array('accepted', $rulesList, true)) {
                    $clean[$field] = false;
                    if (in_array('accepted', $rulesList, true)) {
                        $errors[$field][] = 'val.accepted';
                    }
                } else {
                    $clean[$field] = $nullable ? null : '';
                }
                continue;
            }
            $value = $raw;
            foreach ($rulesList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $err = null;
                switch ($name) {
                    case 'required': case 'nullable': break;
                    case 'string':
                        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) { $err = 'val.string'; }
                        break;
                    case 'max':
                        if (is_string($value) && mb_strlen($value) > (int)$arg) { $err = 'val.max'; }
                        if (is_int($value) && $value > (int)$arg) { $err = 'val.max_num'; }
                        break;
                    case 'min':
                        if (is_string($value) && mb_strlen($value) < (int)$arg) { $err = 'val.min'; }
                        if (is_int($value) && $value < (int)$arg) { $err = 'val.min_num'; }
                        break;
                    case 'int':
                        if (is_int($value) || (is_string($value) && preg_match('/^-?\d{1,12}$/', $value))) { $value = (int)$value; } else { $err = 'val.int'; }
                        break;
                    case 'between':
                        [$lo, $hi] = array_map('intval', explode(',', (string)$arg));
                        if (!is_int($value) || $value < $lo || $value > $hi) { $err = 'val.between'; }
                        break;
                    case 'money':
                        // RM amount "1800" / "1800.50" -> sen integer (no floats).
                        if (is_string($value) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value)) {
                            $parts = explode('.', $value);
                            $value = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '0', 2, '0');
                        } elseif (!is_int($value)) { $err = 'val.money'; }
                        break;
                    case 'email':
                        $v = strtolower((string)$value);
                        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || strlen($v) > 190) { $err = 'val.email'; } else { $value = $v; }
                        break;
                    case 'in':
                        if (!in_array((string)$value, explode(',', (string)$arg), true)) { $err = 'val.in'; }
                        break;
                    case 'date':
                        $d = \DateTime::createFromFormat('!Y-m-d', (string)$value);
                        if (!$d || $d->format('Y-m-d') !== $value) { $err = 'val.date'; }
                        break;
                    case 'datetime':
                        // Accepts HTML datetime-local in Malaysia time, returns UTC 'Y-m-d H:i:s'.
                        $utc = kl_to_utc((string)$value);
                        if ($utc === null) { $err = 'val.datetime'; } else { $value = $utc; }
                        break;
                    case 'bool':
                        $value = in_array($value, [true, 1, '1', 'on', 'yes', 'true'], true);
                        break;
                    case 'accepted':
                        if (!in_array($value, [true, 1, '1', 'on', 'yes', 'true'], true)) { $err = 'val.accepted'; } else { $value = true; }
                        break;
                    case 'regex':
                        if (!preg_match((string)$arg, (string)$value)) { $err = 'val.format'; }
                        break;
                    case 'name':
                        // Personal names: letters (any script), spaces, apostrophes, hyphens, dots, slash, '@' (e.g. A/L, A/P, BIN).
                        if (!preg_match("/^[\\p{L}\\p{M} .'’\\/@()-]{2,150}$/u", (string)$value)) { $err = 'val.name'; }
                        else { $value = mb_strtoupper(preg_replace('/\s+/u', ' ', (string)$value)); }
                        break;
                    case 'text':
                        if (!is_string($value)) { $err = 'val.string'; }
                        break;
                    case 'mykad':
                        $n = MyKad::normalize((string)$value);
                        if ($n === null) { $err = 'val.mykad'; } else { $value = $n; }
                        break;
                    case 'phone':
                        $p = Phone::normalize((string)$value);
                        if ($p === null) { $err = 'val.phone'; } else { $value = $p; }
                        break;
                    case 'jersey':
                        if (is_string($value) && preg_match('/^\d{1,2}$/', $value)) { $value = (int)$value; }
                        if (!is_int($value) || $value < 0 || $value > 99) { $err = 'val.jersey'; }
                        break;
                    case 'colour':
                        if (!preg_match('/^[\p{L} #0-9-]{2,40}$/u', (string)$value)) { $err = 'val.format'; }
                        break;
                    case 'year':
                        if (!preg_match('/^(19|20)\d{2}$/', (string)$value)) { $err = 'val.year'; } else { $value = (int)$value; }
                        break;
                    case 'lat':
                        if (!is_numeric($value) || (float)$value < -90 || (float)$value > 90) { $err = 'val.format'; }
                        break;
                    case 'lng':
                        if (!is_numeric($value) || (float)$value < -180 || (float)$value > 180) { $err = 'val.format'; }
                        break;
                    case 'url':
                        if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', (string)$value)) { $err = 'val.url'; }
                        break;
                    case 'pid':
                        if (!preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string)$value)) { $err = 'val.format'; }
                        break;
                    case 'password':
                        $err = \App\Security\Password::strengthError((string)$value);
                        break;
                    case 'ids':
                        if (!is_array($value)) { $err = 'val.format'; break; }
                        $ids = [];
                        foreach ($value as $x) {
                            if (!is_scalar($x) || !preg_match('/^\d{1,12}$/', (string)$x)) { $err = 'val.format'; break; }
                            $ids[] = (int)$x;
                        }
                        $value = array_values(array_unique($ids));
                        break;
                    default:
                        throw new \LogicException('Unknown validation rule ' . $name);
                }
                if ($err) {
                    $errors[$field][] = $err;
                    break;
                }
            }
            $clean[$field] = $value;
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }
}
