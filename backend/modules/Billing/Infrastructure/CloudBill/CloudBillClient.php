<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure\CloudBill;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Http\Middleware\AssignRequestId;

/**
 * HTTP transport to CloudBill's integration API v1 (docs: CloudBill INTEGRATION_CONTRACT_V1.md, API_STANDARDS.md).
 * The tenant comes from the API key; we never send one. Errors are RFC 9457 problems with a `code`:
 * unreachable, 5xx, 429 and rejected credentials are BillingUnavailable (retry later, an admin may fix the key);
 * other 4xx are BillingRefused carrying CloudBill's code.
 */
final readonly class CloudBillClient
{
    public function __construct(private string $baseUrl, private string $apiKey, private int $timeoutSeconds = 15) {}

    /** "https://billing.example" or ".../api/v1" → the API root. */
    /** The tenant's configured CloudBill connection. */
    public static function forTenant(): self
    {
        $settings = BillingSettings::query()->first();
        if ($settings === null || blank($settings->cloudbill_url) || blank($settings->cloudbill_api_key)) {
            throw new BillingUnavailable('No CloudBill connection is configured.');
        }

        return new self((string) $settings->cloudbill_url, (string) $settings->cloudbill_api_key, config()->integer('cloud-platform.billing.timeout_seconds', 15));
    }

    public static function apiRoot(string $url): string
    {
        return rtrim((string) preg_replace('#/api/v1/?$#', '', rtrim($url, '/')), '/').'/api/v1';
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return Scalar::map($this->send('GET', $path, $query, null)->json());
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function write(string $method, string $path, array $body, string $idempotencyKey): array
    {
        return Scalar::map($this->send($method, $path, $body, $idempotencyKey)->json());
    }

    /** Raw body of a binary resource (e.g. an invoice PDF). */
    public function download(string $path): string
    {
        return $this->send('GET', $path, [], null, 'application/pdf')->body();
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $method, string $path, array $data, ?string $idempotencyKey, ?string $accept = null): Response
    {
        $request = ($accept === null ? Http::acceptJson() : Http::accept($accept))->asJson()->withToken($this->apiKey)->timeout($this->timeoutSeconds)->connectTimeout(5)
            ->withHeaders(array_filter([
                'Idempotency-Key' => $idempotencyKey === null ? null : Str::limit($idempotencyKey, 255, ''),
                'X-Request-Id' => is_string($id = Context::get(AssignRequestId::CONTEXT_KEY)) ? $id : null,
            ]));
        $url = self::apiRoot($this->baseUrl).'/'.ltrim($path, '/');

        try {
            $response = $method === 'GET' ? $request->get($url, $data) : $request->send($method, $url, ['json' => $data]);
        } catch (ConnectionException $exception) {
            throw new BillingUnavailable('CloudBill is unreachable: '.$exception->getMessage(), previous: $exception);
        }
        if ($response->successful()) {
            return $response;
        }

        $code = is_string($response->json('code')) ? $response->json('code') : null;
        $detail = is_string($response->json('detail')) ? $response->json('detail') : (is_string($response->json('title')) ? $response->json('title') : $response->reason());
        $message = "CloudBill {$response->status()}".($code === null ? '' : " {$code}").": {$detail}";
        if ($response->serverError() || in_array($response->status(), [401, 403, 408, 429], true)) {
            throw new BillingUnavailable($message);
        }

        $fields = [];
        foreach (is_array($response->json('errors')) ? $response->json('errors') : [] as $error) {
            if (is_array($error) && is_string($error['field'] ?? null) && is_string($error['message'] ?? null)) {
                $fields[$error['field']] ??= $error['message'];
            }
        }

        throw new BillingRefused($message, $code, null, $fields);
    }
}
