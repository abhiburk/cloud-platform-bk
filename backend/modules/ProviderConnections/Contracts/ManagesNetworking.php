<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\NetworkSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\PublicIpSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capabilities network.networks, network.public_ips and network.firewall. All methods @throws ProviderException */
interface ManagesNetworking
{
    public function createNetwork(NetworkSpec $spec): OperationHandle;

    public function deleteNetwork(string $networkExternalId): OperationHandle;

    public function allocatePublicIp(PublicIpSpec $spec): OperationHandle;

    public function releasePublicIp(string $publicIpExternalId): OperationHandle;

    public function createFirewallRule(FirewallRuleSpec $spec): OperationHandle;

    public function deleteFirewallRule(string $ruleExternalId): OperationHandle;
}
