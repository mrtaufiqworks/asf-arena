<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Validator;
use App\Core\View;
use App\Security\UploadGuard;
use App\Services\AuthService;
use App\Services\EditionService;

abstract class Controller
{
    protected function view(string $tpl, array $data = [], string $layout = 'layouts/app'): Response
    {
        return Response::html(View::render($tpl, $data, $layout));
    }

    protected function publicView(string $tpl, array $data = []): Response
    {
        return $this->view($tpl, $data, 'layouts/public');
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function user(): array
    {
        return AuthService::require();
    }

    protected function back(Request $r, ?string $msgKey = null, string $type = 'success'): Response
    {
        if ($msgKey) {
            flash($type, t($msgKey));
        }
        return Response::redirect(safe_back($r));
    }

    protected function redirect(string $path, ?string $msgKey = null, string $type = 'success'): Response
    {
        if ($msgKey) {
            flash($type, t($msgKey));
        }
        return Response::redirect($path);
    }

    protected function validate(Request $r, array $rules): array
    {
        return Validator::check($r->body, $rules);
    }

    protected function upload(Request $r, string $field, string $policy, bool $required = true): ?array
    {
        $f = $r->file($field);
        if (!$f) {
            if ($required) {
                throw new \App\Core\ValidationException([$field => ['val.required']]);
            }
            return null;
        }
        return UploadGuard::accept($f, $policy);
    }

    protected function uploads(Request $r, string $field, string $policy, int $max = 5, bool $required = true): array
    {
        $files = $r->fileList($field);
        if (!$files && $required) {
            throw new \App\Core\ValidationException([$field => ['val.required']]);
        }
        if (count($files) > $max) {
            throw new RuleException('upload.too_many', ['n' => $max], 422);
        }
        return array_map(fn($f) => UploadGuard::accept($f, $policy), $files);
    }

    /** Mandatory reason field for audited actions. */
    protected function reason(Request $r, string $field = 'reason'): string
    {
        $v = trim((string)($r->body[$field] ?? ''));
        if (mb_strlen($v) < 3 || mb_strlen($v) > 500) {
            throw new \App\Core\ValidationException([$field => ['val.reason_required']]);
        }
        return $v;
    }

    protected function activeEdition(): array
    {
        return EditionService::requireActive();
    }

    protected function idParam(Request $r, string $key = 'id'): int
    {
        $v = $r->params[$key] ?? '';
        if (!preg_match('/^\d{1,12}$/', (string)$v)) {
            throw new HttpException(404);
        }
        return (int)$v;
    }
}
