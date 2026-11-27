<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Rolls back an idempotent request's transaction (claim included) while still returning its 5xx response. */
final class IdempotencyRollback extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('Idempotent request failed; transaction rolled back.');
    }
}
