<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Controllers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Modules\Shared\Contracts\HealthCheck;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Liveness and readiness probes. Responses name each check and say ok/fail only — never versions, hosts
 * or error messages. Failures are logged with full detail for operators.
 */
final readonly class HealthController
{
    public function __construct(
        private Container $container,
        private LoggerInterface $logger,
    ) {}

    /** GET /up — the process can serve HTTP. No dependency checks. */
    public function live(): JsonResponse
    {
        return $this->respond(['status' => 'ok'], 200);
    }

    /** GET /ready — database, Redis, queue workers and scheduler are working. */
    public function ready(): JsonResponse
    {
        $results = [];
        $ready = true;

        /** @var list<class-string<HealthCheck>> $checks */
        $checks = config('cloud-platform.health.checks', []);

        foreach ($checks as $class) {
            $check = $this->container->make($class);
            if (! $check instanceof HealthCheck) {
                throw new \LogicException("{$class} must implement ".HealthCheck::class.'.');
            }

            try {
                $healthy = $check->check();
            } catch (Throwable $exception) {
                $healthy = false;
                $this->logger->error('Readiness check failed', ['check' => $check->name(), 'exception' => $exception]);
            }

            $results[$check->name()] = $healthy ? 'ok' : 'fail';
            $ready = $ready && $healthy;
        }

        return $this->respond(['status' => $ready ? 'ready' : 'not_ready', 'checks' => $results], $ready ? 200 : 503);
    }

    /** @param  array<string, mixed>  $body */
    private function respond(array $body, int $status): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store']);
    }
}
