<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** SLA reporting: per priority, tickets opened in the period, targets met, average first response. */
final class SlaReport
{
    /** @return list<array{priority: string, tickets: int, with_sla: int, response_met: int, resolution_met: int, avg_first_response_minutes: int|null}> */
    public static function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('tickets')->where('tenant_id', app(TenantContext::class)->tenantId())
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('priority, count(*) AS tickets, count(sla_policy_id) AS with_sla,
                count(*) FILTER (WHERE sla_policy_id IS NOT NULL AND NOT response_breached AND first_responded_at IS NOT NULL) AS response_met,
                count(*) FILTER (WHERE sla_policy_id IS NOT NULL AND NOT resolution_breached AND resolved_at IS NOT NULL) AS resolution_met,
                round(avg(extract(epoch FROM first_responded_at - created_at) / 60)) AS avg_first_response')
            ->groupBy('priority')->get();
        $order = array_flip(['urgent', 'high', 'normal', 'low']);

        $result = array_map(static fn (object $r): array => ['priority' => Scalar::string($r->priority ?? null), 'tickets' => Scalar::int($r->tickets ?? 0),
            'with_sla' => Scalar::int($r->with_sla ?? 0), 'response_met' => Scalar::int($r->response_met ?? 0), 'resolution_met' => Scalar::int($r->resolution_met ?? 0),
            'avg_first_response_minutes' => is_numeric($r->avg_first_response ?? null) ? (int) $r->avg_first_response : null], $rows->all());
        usort($result, static fn (array $a, array $b): int => ($order[$a['priority']] ?? 9) <=> ($order[$b['priority']] ?? 9));

        return $result;
    }
}
