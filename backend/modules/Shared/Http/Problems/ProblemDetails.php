<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Problems;

use Illuminate\Http\JsonResponse;

/** RFC 9457 problem details document (docs/API_STANDARDS.md §3). */
final readonly class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    /**
     * @param  list<array{field: string, code: string, message: string}>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public int $status,
        public string $code,
        public string $title,
        public ?string $detail = null,
        public array $errors = [],
        public array $headers = [],
    ) {}

    public function toResponse(string $typeBaseUrl, ?string $requestId): JsonResponse
    {
        $body = [
            'type' => $typeBaseUrl.'/'.$this->code,
            'title' => $this->title,
            'status' => $this->status,
            'code' => $this->code,
        ];

        if ($this->detail !== null && $this->detail !== '') {
            $body['detail'] = $this->detail;
        }

        $body['request_id'] = $requestId;

        if ($this->errors !== []) {
            $body['errors'] = $this->errors;
        }

        return new JsonResponse(
            data: $body,
            status: $this->status,
            headers: array_merge($this->headers, ['Content-Type' => self::CONTENT_TYPE]),
            options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
