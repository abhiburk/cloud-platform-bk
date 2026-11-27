<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class ApiIndexController
{
    /**
     * API index.
     *
     * Entry point of the versioned API: name, version and where the documentation is.
     *
     * @unauthenticated
     *
     * @response array{data: array{object: 'api', name: string, version: 'v1', documentation_url: string}}
     */
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'object' => 'api',
            'name' => config()->string('app.name'),
            'version' => 'v1',
            'documentation_url' => url('/docs/api'),
        ]]);
    }
}
