<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Data\ResourcePage;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;

/**
 * CloudStack virtual machines (Phase 8): discovery (listVirtualMachines) and lifecycle — startVirtualMachine,
 * stopVirtualMachine, rebootVirtualMachine, destroyVirtualMachine (async jobs), changeServiceForVirtualMachine
 * (resize while stopped, sync), recoverVirtualMachine (sync).
 */
final readonly class CloudStackCompute
{
    public function __construct(private CloudStackClient $client) {}

    public function instances(?string $cursor): ResourcePage
    {
        $page = max(1, (int) ($cursor ?? '1'));
        $response = $this->client->query('listVirtualMachines', ['listall' => 'true', 'page' => (string) $page, 'pagesize' => (string) CloudStackInventory::PAGE_SIZE]);
        $accounts = $this->accountIds();

        $items = [];
        foreach (is_array($response['virtualmachine'] ?? null) ? $response['virtualmachine'] : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                /** @var array<string, mixed> $row */
                $items[] = $this->map($row, $accounts);
            }
        }
        $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($items);

        return new ResourcePage($items, $page * CloudStackInventory::PAGE_SIZE < $total ? (string) ($page + 1) : null);
    }

    public function describe(string $externalId): DiscoveredResource
    {
        $rows = $this->client->query('listVirtualMachines', ['id' => $externalId, 'listall' => 'true'])['virtualmachine'] ?? null;
        $row = is_array($rows) && is_array($rows[0] ?? null) ? $rows[0] : null;
        if ($row === null) {
            throw new ProviderNotFound("CloudStack has no virtual machine {$externalId}.");
        }

        /** @var array<string, mixed> $row */
        return $this->map($row, $this->accountIds());
    }

    public function start(string $id): OperationHandle
    {
        return $this->client->submit('startVirtualMachine', ['id' => $id]);
    }

    public function stop(string $id, bool $force): OperationHandle
    {
        return $this->client->submit('stopVirtualMachine', ['id' => $id, 'forced' => $force ? 'true' : 'false']);
    }

    public function reboot(string $id): OperationHandle
    {
        return $this->client->submit('rebootVirtualMachine', ['id' => $id]);
    }

    /** CloudStack resizes by switching the service offering; the machine must be stopped. */
    public function resize(string $id, ResizeSpec $spec): OperationHandle
    {
        $offering = $spec->providerOptions['compute_offering_external_id'] ?? null;
        if (! is_string($offering) || $offering === '') {
            throw new ProviderRejected('Resizing on CloudStack needs the target compute offering.');
        }

        // submit(), not query(): a write whose outcome is unknown after a timeout must be verified, not retried.
        return $this->client->submit('changeServiceForVirtualMachine', ['id' => $id, 'serviceofferingid' => $offering]);
    }

    /** Destroy without expunge, so it stays recoverable until CloudStack's expunge delay passes. */
    public function destroy(string $id): OperationHandle
    {
        return $this->client->submit('destroyVirtualMachine', ['id' => $id, 'expunge' => 'false']);
    }

    public function recover(string $id): OperationHandle
    {
        return $this->client->submit('recoverVirtualMachine', ['id' => $id]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $accounts  "domainid|accountname" => account id
     */
    private function map(array $row, array $accounts): DiscoveredResource
    {
        $str = static fn (string $key): string => is_scalar($row[$key] ?? null) ? (string) $row[$key] : '';
        $ips = [];
        foreach (is_array($row['nic'] ?? null) ? $row['nic'] : [] as $nic) {
            if (is_array($nic) && is_string($nic['ipaddress'] ?? null)) {
                $ips[] = $nic['ipaddress'];
            }
        }

        return new DiscoveredResource(
            ResourceType::ComputeInstance,
            $str('id'),
            $str('displayname') !== '' ? $str('displayname') : $str('name'),
            self::state($str('state')),
            $str('zoneid') ?: null,
            $accounts[$str('domainid').'|'.$str('account')] ?? null,
            [
                'provider_state' => $str('state'),
                'hostname' => $str('name'),
                'cpu_cores' => is_numeric($row['cpunumber'] ?? null) ? (int) $row['cpunumber'] : null,
                'memory_mb' => is_numeric($row['memory'] ?? null) ? (int) $row['memory'] : null,
                'compute_offering_id' => $str('serviceofferingid'),
                'template_id' => $str('templateid'),
                'ip_addresses' => implode(', ', $ips),
            ],
        );
    }

    private static function state(string $state): ResourceState
    {
        return match ($state) {
            'Running' => ResourceState::Running,
            'Stopped' => ResourceState::Stopped,
            'Starting', 'Stopping', 'Migrating', 'Restoring' => ResourceState::Transitioning,
            'Destroyed' => ResourceState::Destroyed,
            'Expunging' => ResourceState::Deleting,
            'Error' => ResourceState::Error,
            default => ResourceState::Unknown,
        };
    }

    /** @return array<string, string> "domainid|accountname" => account id (VMs name their account, not its id) */
    private function accountIds(): array
    {
        $map = [];
        for ($page = 1; ; $page++) {
            $response = $this->client->query('listAccounts', ['listall' => 'true', 'page' => (string) $page, 'pagesize' => (string) CloudStackInventory::PAGE_SIZE]);
            $rows = is_array($response['account'] ?? null) ? $response['account'] : [];
            foreach ($rows as $row) {
                if (is_array($row) && is_string($row['id'] ?? null) && is_string($row['name'] ?? null) && is_string($row['domainid'] ?? null)) {
                    $map[$row['domainid'].'|'.$row['name']] = $row['id'];
                }
            }
            $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows);
            if ($rows === [] || $page * CloudStackInventory::PAGE_SIZE >= $total) {
                return $map;
            }
        }
    }
}
