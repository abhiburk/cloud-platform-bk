<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Illuminate\Support\Facades\Date;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\ProviderConnections\Contracts\Data\UsagePage;
use Modules\ProviderConnections\Contracts\Data\UsageRecord;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\Shared\Domain\Scalar;

/**
 * CloudStack Usage Server records (`listUsageRecords`, admin-wide, paged), mapped onto canonical meters (Phase 13).
 * Types we do not map (ISO, load balancer, VPN…) are returned with no meter, so they are kept verbatim but not
 * normalised. Storage usage is converted to GiB-hours from the record's raw hours and size in bytes.
 */
final readonly class CloudStackUsage
{
    /** usagetype => [meter, resource type] */
    private const TYPES = [
        1 => [UsageMeter::InstanceRunning, ResourceType::ComputeInstance],
        2 => [UsageMeter::InstanceAllocated, ResourceType::ComputeInstance],
        3 => [UsageMeter::PublicIpAllocated, ResourceType::PublicIp],
        4 => [UsageMeter::NetworkBytesSent, ResourceType::Network],
        5 => [UsageMeter::NetworkBytesReceived, ResourceType::Network],
        6 => [UsageMeter::VolumeStorage, ResourceType::StorageVolume],
        7 => [UsageMeter::TemplateStorage, null],
        9 => [UsageMeter::SnapshotStorage, ResourceType::StorageSnapshot],
        21 => [UsageMeter::DiskReadOps, ResourceType::StorageVolume],
        22 => [UsageMeter::DiskWriteOps, ResourceType::StorageVolume],
        23 => [UsageMeter::DiskReadBytes, ResourceType::StorageVolume],
        24 => [UsageMeter::DiskWriteBytes, ResourceType::StorageVolume],
    ];

    private const GIB = '1073741824';

    public function __construct(private CloudStackClient $client) {}

    public function page(UsageWindow $window, ?string $cursor): UsagePage
    {
        $page = max(1, (int) ($cursor ?? '1'));
        // enddate is inclusive in CloudStack: a [day, day+1) window is startdate = enddate = day.
        $response = $this->client->query('listUsageRecords', [
            'startdate' => $window->from->utc()->toDateString(),
            'enddate' => $window->to->utc()->subDay()->toDateString(),
            'page' => (string) $page,
            'pagesize' => (string) CloudStackInventory::PAGE_SIZE,
        ]);

        $records = [];
        $rows = is_array($response['usagerecord'] ?? null) ? $response['usagerecord'] : [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $record = self::map($row);
                if ($record !== null) {
                    $records[] = $record;
                }
            }
        }
        $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows);

        return new UsagePage($records, $page * CloudStackInventory::PAGE_SIZE < $total ? (string) ($page + 1) : null);
    }

    /** @param  array<string, mixed>  $row */
    private static function map(array $row): ?UsageRecord
    {
        $s = static fn (string $k): string => is_scalar($row[$k] ?? null) ? (string) $row[$k] : '';
        $type = (int) $s('usagetype');
        $start = $s('startdate');
        $end = $s('enddate');
        if ($start === '' || $end === '' || ! is_numeric($s('rawusage'))) {
            return null;
        }
        [$meter, $resourceType] = self::TYPES[$type] ?? [null, null];
        $hours = self::decimal($s('rawusage'));

        $quantity = $meter?->unit() === 'gib_hour' ? bcdiv(bcmul(Scalar::decimal($hours), Scalar::decimal($s('size')), 9), self::GIB, 9) : $hours;

        return new UsageRecord(
            $resourceType,
            $s('usageid') !== '' ? $s('usageid') : $s('virtualmachineid'),
            $meter,
            $quantity,
            Date::parse(str_replace("'", '', $start))->utc()->toImmutable(),
            Date::parse(str_replace("'", '', $end))->utc()->toImmutable(),
            array_filter([
                'offering_id' => $s('offeringid') ?: null,
                'template_id' => $s('templateid') ?: null,
                'cpu_cores' => is_numeric($row['cpunumber'] ?? null) ? (int) $row['cpunumber'] : null,
                'memory_mb' => is_numeric($row['memory'] ?? null) ? (int) $row['memory'] : null,
                'zone_id' => $s('zoneid') ?: null,
                'provider_usage_type' => $type,
            ], static fn (mixed $v): bool => $v !== null),
            implode('|', [$type, $s('usageid'), $start, $end, $s('offeringid'), $s('templateid'), $s('rawusage'), $s('size')]),
            $row,
            $s('accountid') ?: null,
        );
    }

    /** CloudStack sends hours as "24.000000" or occasionally exponent notation for tiny values. */
    private static function decimal(string $value): string
    {
        if (preg_match('/^\d+(\.\d+)?$/D', $value) === 1) {
            return $value; // exact decimal string: no float conversion
        }

        return is_numeric($value) && (float) $value >= 0 ? number_format((float) $value, 9, '.', '') : '0';
    }
}
