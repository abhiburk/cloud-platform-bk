<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Support\Fixtures;

/*
| Every /api/v1 route must appear in the OpenAPI document (docs/API_STANDARDS.md §9): an endpoint the generator
| cannot document fails here, so the docs and the portal's generated types stay complete.
*/

it('documents every API route', function (): void {
    $document = $this->actingAs(Fixtures::staff($this->tenant), 'staff')->getJson('/docs/api.json')->assertOk()->json();

    $missing = [];
    foreach (Router::getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        if ($route->uri() !== 'api/v1' && ! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }
        $path = '/'.ltrim(substr($route->uri(), strlen('api/v1')), '/');
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            if (! isset($document['paths'][$path][strtolower($method)])) {
                $missing[] = "{$method} {$route->uri()}";
            }
        }
    }

    expect($missing)->toBe([]);
});

it('publishes the API reference by default, and can keep it for staff only', function (): void {
    $this->get('/docs/api')->assertOk();
    config(['cloud-platform.api.public_docs' => false]);
    $this->get('/docs/api')->assertForbidden();
});
