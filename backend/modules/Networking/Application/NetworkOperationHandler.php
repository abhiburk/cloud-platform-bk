<?php

declare(strict_types=1);

namespace Modules\Networking\Application;

use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\ResourceOperationHandler;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\NetworkSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\PublicIpSpec;
use Modules\ProviderConnections\Contracts\Data\VpcSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\ManagesNetworking;
use Modules\Shared\Domain\Scalar;

/** Sends network.* operations through the resource's own connection. */
final class NetworkOperationHandler extends ResourceOperationHandler
{
    public function submit(OperationContext $operation): OperationHandle
    {
        $r = $operation->request;
        $owner = [
            'account_name' => Scalar::nullableString($r['account_name'] ?? null),
            'domain_id' => Scalar::nullableString($r['domain_id'] ?? null),
        ];
        $account = Scalar::nullableString($r['account_external_id'] ?? null);
        $zone = Scalar::nullableString($r['zone_external_id'] ?? null) ?? '';

        return match ($operation->type) {
            'network.network.create' => $this->net($operation, Capability::NetworkNetworks)->createNetwork(new NetworkSpec(
                $zone, Scalar::string($r['name'] ?? null), Scalar::nullableString($r['cidr'] ?? null), $account,
                [...$owner, 'network_offering_id' => Scalar::string($r['network_offering_id'] ?? null), 'vpc_id' => Scalar::nullableString($r['vpc_external_id'] ?? null),
                    'gateway' => Scalar::nullableString($r['gateway'] ?? null), 'netmask' => Scalar::nullableString($r['netmask'] ?? null)],
            )),
            'network.vpc.create' => $this->net($operation, Capability::NetworkVpc)->createVpc(new VpcSpec(
                $zone, Scalar::string($r['name'] ?? null), Scalar::string($r['cidr'] ?? null), $account, $owner,
            )),
            'network.public_ip.allocate' => $this->net($operation, Capability::NetworkPublicIps)->allocatePublicIp(new PublicIpSpec(
                $zone, Scalar::nullableString($r['network_external_id'] ?? null), $account, Scalar::nullableString($r['vpc_external_id'] ?? null), $owner,
            )),
            'network.network.delete' => $this->net($operation, Capability::NetworkNetworks)->deleteNetwork($this->target($operation)->externalId),
            'network.vpc.delete' => $this->net($operation, Capability::NetworkVpc)->deleteVpc($this->target($operation)->externalId),
            'network.public_ip.release' => $this->net($operation, Capability::NetworkPublicIps)->releasePublicIp($this->target($operation)->externalId),
            'network.firewall_rule.create' => $this->net($operation, Capability::NetworkFirewall)->createFirewallRule(new FirewallRuleSpec(
                $this->target($operation)->externalId, Scalar::string($r['protocol'] ?? null),
                is_int($r['start_port'] ?? null) ? $r['start_port'] : null, is_int($r['end_port'] ?? null) ? $r['end_port'] : null,
                Scalar::strings(is_array($r['source_cidrs'] ?? null) ? $r['source_cidrs'] : []),
            )),
            'network.firewall_rule.delete' => $this->net($operation, Capability::NetworkFirewall)->deleteFirewallRule($this->target($operation)->externalId),
            'network.interface.add' => $this->net($operation, Capability::NetworkNetworks)->addNic($this->target($operation)->externalId, Scalar::string($r['network_external_id'] ?? null)),
            'network.interface.remove' => $this->net($operation, Capability::NetworkNetworks)->removeNic($this->machineOf($operation), $this->target($operation)->externalId),
            default => throw new \LogicException("Unknown network operation {$operation->type}."),
        };
    }

    private function machineOf(OperationContext $operation): string
    {
        $nic = $this->target($operation);
        $machine = $nic->parentId === null ? null : $this->resources->find($nic->parentId);

        return ($machine === null ? null : $machine->externalId) ?? throw new ProviderNotFound('The interface is not attached to a known machine.');
    }

    private function net(OperationContext $operation, Capability $capability): ManagesNetworking
    {
        return $this->adapters->withCapability($operation->connectionId, $capability, ManagesNetworking::class);
    }
}
