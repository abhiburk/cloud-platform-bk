<?php

declare(strict_types=1);

namespace Modules\Usage\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Data\UsageRecord as ProviderUsage;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Domain\Models\UsageRawRecord;
use Modules\Usage\Domain\Models\UsageRecord;

/**
 * Stores what a provider reported (Phase 13): the original record once (by source key), and a normalised record per
 * identity (connection, meter, provider resource, interval, dimensions). The same fact again is a duplicate; a changed
 * quantity is a correction — a new version that supersedes the previous one, which is kept.
 */
final readonly class UsageNormalizer
{
    public const CREATED = 'created';

    public const DUPLICATE = 'duplicate';

    public const CORRECTED = 'corrected';

    public const UNMAPPED = 'unmapped';

    public function __construct(private ResourceDirectory $resources) {}

    /** @return self::CREATED|self::DUPLICATE|self::CORRECTED|self::UNMAPPED */
    public function store(string $connectionId, string $runId, ProviderUsage $usage): string
    {
        return DB::transaction(function () use ($connectionId, $runId, $usage): string {
            $raw = $this->raw($connectionId, $runId, $usage);
            if ($usage->meter === null) {
                return self::UNMAPPED; // kept verbatim, not normalised
            }

            $quantity = self::decimal($usage->quantity);
            $identity = hash('sha256', implode('|', [
                $usage->meter->value, $usage->resourceExternalId, $usage->periodStart->utc()->toIso8601ZuluString(), $usage->periodEnd->utc()->toIso8601ZuluString(),
                json_encode(self::sorted($usage->attributes)),
            ]));
            $current = UsageRecord::query()->where('connection_id', $connectionId)->where('identity_key', $identity)->where('status', 'current')->lockForUpdate()->first();
            if ($current !== null && bccomp(Scalar::decimal($current->quantity), Scalar::decimal($quantity), 9) === 0) {
                return self::DUPLICATE;
            }

            $resource = $usage->resourceType === null ? null : $this->resources->findByExternalId($connectionId, $usage->resourceType, $usage->resourceExternalId);
            $version = $current === null ? 1 : $current->version + 1;
            $current?->forceFill(['status' => 'superseded'])->save();
            UsageRecord::query()->create([
                'connection_id' => $connectionId,
                'raw_record_id' => $raw->id,
                'identity_key' => $identity,
                'version' => $version,
                'status' => 'current',
                'supersedes_id' => $current?->id,
                'event_id' => 'usage:'.substr($identity, 0, 48).':v'.$version,
                'resource_id' => $resource?->id,
                'customer_id' => $resource?->customerId,
                'resource_type' => $usage->resourceType?->value,
                'provider_resource_id' => $usage->resourceExternalId,
                'meter' => $usage->meter->value,
                'unit' => $usage->meter->unit(),
                'quantity' => $quantity,
                'period_start' => $usage->periodStart,
                'period_end' => $usage->periodEnd,
                'attributes' => self::sorted($usage->attributes),
                'delivery_status' => self::deliveryStatus($resource),
                'collected_at' => Date::now(),
            ]);

            return $current === null ? self::CREATED : self::CORRECTED;
        });
    }

    /**
     * Billing readiness from the resource's billing decision (ADR-0007): only billable usage waits for delivery;
     * usage of resources without a decision (or not yet known) is held, never sent by accident.
     */
    public static function deliveryStatus(?ResourceSummary $resource): string
    {
        return match ($resource?->billingMode) {
            'billable', 'existing_association' => 'pending',
            'non_billable' => 'not_billable',
            default => 'held',
        };
    }

    private function raw(string $connectionId, string $runId, ProviderUsage $usage): UsageRawRecord
    {
        $key = $usage->sourceKey !== '' ? hash('sha256', $usage->sourceKey) : hash('sha256', (string) json_encode(self::sorted($usage->raw)));
        $existing = UsageRawRecord::query()->where('connection_id', $connectionId)->where('source_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(static fn (): UsageRawRecord => UsageRawRecord::query()->create([
                'connection_id' => $connectionId, 'run_id' => $runId, 'source_key' => $key, 'payload' => $usage->raw, 'received_at' => Date::now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return UsageRawRecord::query()->where('connection_id', $connectionId)->where('source_key', $key)->firstOrFail();
        }
    }

    /** "1.50000" → "1.5"; refuses anything that is not a non-negative decimal. */
    public static function decimal(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d+(\.\d+)?$/D', $value) !== 1) {
            throw new \InvalidArgumentException("Usage quantity must be a non-negative decimal, got \"{$value}\".");
        }
        $normalized = bcadd(Scalar::decimal($value), '0', 9);

        return str_contains($normalized, '.') ? rtrim(rtrim($normalized, '0'), '.') : $normalized;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
