<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\NetworkSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\PublicIpSpec;
use Modules\ProviderConnections\Contracts\Data\VpcSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capabilities network.networks, network.vpc, network.public_ips and network.firewall. All methods @throws ProviderException */
interface ManagesNetworking
{
    public function createNetwork(NetworkSpec $spec): OperationHandle;

    public function deleteNetwork(string $networkExternalId): OperationHandle;

    /** Capability network.vpc. */
    public function createVpc(VpcSpec $spec): OperationHandle;

    public function deleteVpc(string $vpcExternalId): OperationHandle;

    /** Adds a network interface on the network to the instance (network.networks). */
    public function addNic(string $instanceExternalId, string $networkExternalId): OperationHandle;

    public function removeNic(string $instanceExternalId, string $nicExternalId): OperationHandle;

    public function allocatePublicIp(PublicIpSpec $spec): OperationHandle;

    public function releasePublicIp(string $publicIpExternalId): OperationHandle;

    public function createFirewallRule(FirewallRuleSpec $spec): OperationHandle;

    public function deleteFirewallRule(string $ruleExternalId): OperationHandle;
}
