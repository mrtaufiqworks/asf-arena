<?php
declare(strict_types=1);

namespace App\Core;

/** Per-request context values (request id, router, old input, field errors, ...). */
final class Ctx
{
    /** @var array<string,mixed> */
    public static array $v = [];
}
