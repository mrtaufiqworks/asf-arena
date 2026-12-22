<?php
declare(strict_types=1);

namespace App\Core;

/** Loaded via ErrorHandler; groups small exception classes. */
class HttpException extends \RuntimeException
{
    public function __construct(public int $status, string $message = '', public array $extra = [])
    {
        parent::__construct($message, $status);
    }
}

final class ValidationException extends \RuntimeException
{
    public function __construct(public array $errors, string $message = 'validation')
    {
        parent::__construct($message, 422);
    }
}

/** A business-rule violation with a translatable, user-safe message key. */
final class RuleException extends \RuntimeException
{
    public function __construct(public string $key, public array $params = [], public int $status = 409)
    {
        parent::__construct($key, $status);
    }
}

final class StepUpRequired extends \RuntimeException
{
}
