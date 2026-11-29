<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Caddy's on-demand TLS "ask" (ADR-0014): a certificate is requested only for verified tenant hostnames, so nobody
 * can make the server obtain certificates for arbitrary names. Internal: Caddy calls it on a private listener.
 */
final class TlsAskController
{
    public function __invoke(Request $request): Response
    {
        $domain = strtolower(trim((string) $request->query('domain', '')));
        $verified = $domain !== '' && DB::table('tenant_domains as d')->join('tenants as t', 't.id', '=', 'd.tenant_id')
            ->where('d.hostname', $domain)->whereNotNull('d.verified_at')->where('t.status', 'active')->exists();

        return new Response('', $verified ? 200 : 404);
    }
}
