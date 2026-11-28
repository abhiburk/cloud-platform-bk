<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Exceptions\OutcomeUnknown;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRateLimited;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;

/**
 * HTTP client for ONE CloudStack connection (its own endpoint, keys and limits). Every failure becomes a standard
 * provider exception with a staff-safe message: request URLs (which carry apiKey and signature), secrets and raw
 * responses never appear in messages, previous exceptions or logs.
 *
 * Requests use signature version 3 with an `expires` timestamp, so a captured URL cannot be replayed later.
 */
final readonly class CloudStackClient
{
    /** CloudStack ApiErrorCode values that mean "the request was refused", by meaning. */
    private const AUTH_ERRORS = [401, 511];

    private const RATE_LIMITED = 429;

    public function __construct(
        private string $endpointUrl,
        #[\SensitiveParameter] private string $apiKey,
        #[\SensitiveParameter] private string $secretKey,
        private string $limiterKey,
        private int $timeoutSeconds = 30,
        private int $connectTimeoutSeconds = 5,
        private bool $verifyTls = true,
        private int $requestsPerSecond = 10,
        private int $maxThrottleWaitSeconds = 10,
    ) {}

    /**
     * A read-only command. A timeout is safe to retry (ProviderUnavailable).
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed> the command's response object
     */
    public function query(string $command, array $params = []): array
    {
        return $this->send($command, $params, mutating: false);
    }

    /**
     * A state-changing command. Asynchronous commands return their job id (and the new resource id when CloudStack
     * reports it) to poll with queryAsyncJobResult; a timeout after sending is OutcomeUnknown — never resubmit.
     *
     * @param  array<string, string>  $params
     */
    public function submit(string $command, array $params = []): OperationHandle
    {
        $response = $this->send($command, $params, mutating: true);
        $id = is_string($response['id'] ?? null) ? $response['id'] : null;
        // Synchronous creates answer with the object nested, e.g. {"network": {"id": …}}.
        foreach ($id === null ? $response : [] as $value) {
            if (is_array($value) && is_string($value['id'] ?? null)) {
                $id = $value['id'];
                break;
            }
        }

        return is_string($response['jobid'] ?? null)
            ? OperationHandle::pending($response['jobid'], $id)
            : OperationHandle::completed($id);
    }

    /**
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    private function send(string $command, array $params, bool $mutating): array
    {
        $this->throttle();

        $query = CloudStackSigner::signedQuery([
            ...$params,
            'command' => $command,
            'response' => 'json',
            'apiKey' => $this->apiKey,
            'signatureVersion' => '3',
            'expires' => Date::now()->addMinutes(10)->utc()->format('Y-m-d\TH:i:sO'),
        ], $this->secretKey);

        try {
            $response = Http::acceptJson()
                ->timeout($this->timeoutSeconds)
                ->connectTimeout($this->connectTimeoutSeconds)
                ->withOptions(['verify' => $this->verifyTls])
                ->get($this->endpointUrl.(str_contains($this->endpointUrl, '?') ? '&' : '?').$query);
        } catch (ConnectionException $exception) {
            throw $this->connectionFailure($exception, $mutating);
        }

        return $this->parse($command, $response);
    }

    /** @return array<string, mixed> */
    private function parse(string $command, Response $response): array
    {
        $body = $response->json();
        $key = strtolower($command).'response';
        $payload = is_array($body) && is_array($body[$key] ?? null) ? $body[$key] : null;

        if ($payload === null) {
            // A proxy page, a login page, a wrong URL: not a CloudStack API answer.
            if ($response->status() === self::RATE_LIMITED) {
                throw new ProviderRateLimited('CloudStack is rate limiting requests.', $this->retryAfter($response));
            }
            throw $response->serverError()
                ? new ProviderUnavailable("CloudStack endpoint answered HTTP {$response->status()}.")
                : new ProviderUnavailable("The endpoint did not return a CloudStack API response (HTTP {$response->status()}). Check the API URL, e.g. https://cloud.example.com/client/api.");
        }

        $code = $payload['errorcode'] ?? null;
        if ($code === null && $response->successful()) {
            /** @var array<string, mixed> $payload */
            return $payload;
        }

        throw $this->apiError(is_numeric($code) ? (int) $code : $response->status(), $payload, $response);
    }

    /** @param  array<mixed>  $payload */
    private function apiError(int $code, array $payload, Response $response): ProviderException
    {
        $text = is_string($payload['errortext'] ?? null) ? Str::limit($payload['errortext'], 300) : 'no details';

        return match (true) {
            in_array($code, self::AUTH_ERRORS, true) => new ProviderAuthFailed("CloudStack rejected the API key or signature ({$code}): {$text}"),
            $code === self::RATE_LIMITED => new ProviderRateLimited("CloudStack is rate limiting requests: {$text}", $this->retryAfter($response)),
            $code === 431 && Str::contains($text, ['does not exist', 'Unable to find'], ignoreCase: true) => new ProviderNotFound("CloudStack: {$text}"),
            default => new ProviderRejected("CloudStack refused the request ({$code}): {$text}"),
        };
    }

    /**
     * Connection-level failures. Guzzle's message contains the full URL (apiKey, signature), so only the cURL error
     * number is used and the original exception is not attached.
     */
    private function connectionFailure(ConnectionException $exception, bool $mutating): ProviderException
    {
        $errno = preg_match('/cURL error (\d+)/', $exception->getMessage(), $match) === 1 ? (int) $match[1] : 0;

        return match (true) {
            $errno === 6 => new ProviderUnavailable('CloudStack host name could not be resolved.'),
            $errno === 7 => new ProviderUnavailable('Could not connect to CloudStack (connection refused or no route).'),
            in_array($errno, [35, 51, 58, 60], true) => new ProviderUnavailable('TLS handshake or certificate check with CloudStack failed.'),
            $errno === 28 && $mutating => new OutcomeUnknown('CloudStack did not answer in time; the request may still have been carried out.'),
            $errno === 28 => new ProviderUnavailable('CloudStack did not answer in time.'),
            default => new ProviderUnavailable('Network error while calling CloudStack.'),
        };
    }

    /**
     * Our own per-connection limit, so one busy connection never floods its CloudStack (docs/PROVIDER_ADAPTERS.md §5).
     * It paces requests (waits for the next slot); only if a slot does not free up in time is it reported.
     */
    private function throttle(): void
    {
        $deadline = microtime(true) + $this->maxThrottleWaitSeconds;

        while (RateLimiter::tooManyAttempts($this->limiterKey, $this->requestsPerSecond)) {
            if (microtime(true) >= $deadline) {
                throw new ProviderRateLimited('Request limit for this connection reached.', max(1, RateLimiter::availableIn($this->limiterKey)));
            }
            usleep(50_000);
        }

        RateLimiter::hit($this->limiterKey, 1);
    }

    private function retryAfter(Response $response): int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? max(1, (int) $header) : 1;
    }
}
