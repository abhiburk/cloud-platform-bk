<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Platform\Application\BrandingService;

final class PortalConfigController
{
    /**
     * Portal configuration.
     *
     * What the portal needs before sign-in, for the tenant that owns this (verified) hostname: names, logos, favicon,
     * theme tokens (shadcn base colour, validated OKLCH primary tokens, radius, font id, mode), login variant and
     * texts, visible navigation sections and dashboard widgets in order, support and legal details. Values come from a
     * closed, server-validated set: never CSS, HTML or script. Cached with an ETag; answers 304 when unchanged.
     *
     * @unauthenticated
     *
     * @response array{data: array{object: 'portal_config', name: string, short_name: string|null, product_name: string, powered_by: string|null, logo: array{light: string|null, dark: string|null}, favicon_url: string|null, theme: array{base_color: string, primary: array{light: array<string, string>, dark: array<string, string>}|null, radius: string, font: string, default_mode: string, allow_mode_switch: bool}, login: array{variant: string, headline: string|null, subtext: string|null, image_url: string|null}, navigation: list<string>, dashboard: list<string>, support: array{email: string|null, phone: string|null, hours: string|null, url: string|null, status_url: string|null}, legal: array{name: string|null, address: string|null, terms_url: string|null, privacy_url: string|null, aup_url: string|null}, version: int}}
     */
    public function __invoke(Request $request, BrandingService $branding): JsonResponse|Response
    {
        $body = ['data' => $branding->portalConfig()];
        $etag = '"'.hash('sha256', (string) json_encode($body)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return new Response('', 304, ['ETag' => $etag]);
        }

        return (new JsonResponse($body))->setEtag(trim($etag, '"'))->header('Cache-Control', 'no-cache');
    }
}
