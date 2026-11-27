<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Problems;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Http\Middleware\AssignRequestId;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders exceptions on API, webhook and health routes as RFC 9457 problems (docs/API_STANDARDS.md §3).
 *
 * Internal details (messages of non-domain errors, class names, SQL) appear only with APP_DEBUG;
 * stack traces never. 404s never say what was looked up, so foreign ids look exactly like missing ones.
 */
final class ProblemDetailsRenderer
{
    /** @var array<int, string> */
    private const STATUS_CODES = [
        400 => 'malformed_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        412 => 'version_mismatch',
        413 => 'payload_too_large',
        415 => 'unsupported_media_type',
        422 => 'validation_failed',
        429 => 'rate_limited',
        503 => 'service_unavailable',
    ];

    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(static function (Throwable $exception, Request $request): ?JsonResponse {
            if (! self::appliesTo($request) || $exception instanceof HttpResponseException) {
                return null;
            }

            return (new self)->render($exception);
        });
    }

    public static function appliesTo(Request $request): bool
    {
        return $request->is('api', 'api/*', 'webhooks/*', 'up', 'ready') || $request->expectsJson();
    }

    public function render(Throwable $exception): JsonResponse
    {
        $requestId = Context::get(AssignRequestId::CONTEXT_KEY);

        return $this->toProblem($exception)->toResponse(
            config()->string('cloud-platform.errors.type_base_url'),
            is_string($requestId) ? $requestId : null,
        );
    }

    private function toProblem(Throwable $exception): ProblemDetails
    {
        return match (true) {
            $exception instanceof CloudPlatformException => new ProblemDetails(
                status: $exception->httpStatus(),
                code: $exception->errorCode(),
                title: $exception->title(),
                detail: $exception->getMessage(),
                errors: $exception->errors(),
            ),
            $exception instanceof ValidationException => new ProblemDetails(
                status: 422,
                code: 'validation_failed',
                title: 'Validation failed',
                detail: 'The request contains invalid fields.',
                errors: $this->validationErrors($exception),
            ),
            $exception instanceof AuthenticationException => new ProblemDetails(
                status: 401,
                code: 'unauthenticated',
                title: 'Unauthenticated',
                detail: 'Valid credentials are required.',
            ),
            $exception instanceof PostTooLargeException => new ProblemDetails(
                status: 413,
                code: 'payload_too_large',
                title: 'Payload too large',
            ),
            $exception instanceof HttpExceptionInterface => $this->httpProblem($exception),
            default => $this->internalProblem($exception),
        };
    }

    private function httpProblem(HttpExceptionInterface $exception): ProblemDetails
    {
        $status = $exception->getStatusCode();

        if ($status >= 500) {
            return $this->internalProblem($exception, $status);
        }

        $code = self::STATUS_CODES[$status] ?? 'http_'.$status;
        $detail = $status === 404 ? 'The requested resource was not found.' : $exception->getMessage();

        return new ProblemDetails(
            status: $status,
            code: $code,
            title: $this->title($status, $code),
            detail: $detail,
            headers: $this->headers($exception),
        );
    }

    private function internalProblem(Throwable $exception, int $status = 500): ProblemDetails
    {
        $code = $status === 500 ? 'internal_error' : (self::STATUS_CODES[$status] ?? 'http_'.$status);

        return new ProblemDetails(
            status: $status,
            code: $code,
            title: $this->title($status, $code),
            detail: config()->boolean('app.debug') ? $exception::class.': '.$exception->getMessage() : null,
            headers: $exception instanceof HttpExceptionInterface ? $this->headers($exception) : [],
        );
    }

    /**
     * Keeps headers such as Allow and Retry-After on the problem response.
     *
     * @return array<string, string>
     */
    private function headers(HttpExceptionInterface $exception): array
    {
        $headers = [];

        foreach ($exception->getHeaders() as $name => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, is_scalar(...)));
            }

            if (is_scalar($value)) {
                $headers[(string) $name] = (string) $value;
            }
        }

        return $headers;
    }

    /** @return list<array{field: string, code: string, message: string}> */
    private function validationErrors(ValidationException $exception): array
    {
        $failed = $exception->validator->failed();
        $errors = [];

        foreach ($exception->errors() as $field => $messages) {
            $fieldFailures = $failed[$field] ?? [];
            $rules = is_array($fieldFailures) ? array_keys($fieldFailures) : [];

            foreach (array_values(is_array($messages) ? $messages : []) as $index => $message) {
                $rule = $rules[$index] ?? null;

                $errors[] = [
                    'field' => (string) $field,
                    'code' => is_string($rule) ? Str::snake(class_basename($rule)) : 'invalid',
                    'message' => is_string($message) ? $message : '',
                ];
            }
        }

        return $errors;
    }

    private function title(int $status, string $code): string
    {
        return Response::$statusTexts[$status] ?? ucfirst(str_replace('_', ' ', $code));
    }
}
