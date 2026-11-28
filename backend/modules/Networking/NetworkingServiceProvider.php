<?php

declare(strict_types=1);

namespace Modules\Networking;

use Modules\Networking\Application\NetworkOperationHandler;
use Modules\Networking\Application\NetworkProvisioners;
use Modules\Networking\Domain\NetworkAction;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Networks, VPCs, network interfaces, public IPs and firewall rules through the provider adapters (Phase 9). */
final class NetworkingServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $actions = $this->app->make(ResourceActions::class);
        $actions->registerType(ResourceType::Network, 'network.view', 'network.view', ['cidr', 'network_type', 'gateway']);
        $actions->registerType(ResourceType::Vpc, 'network.view', 'network.view', ['cidr']);
        $actions->registerType(ResourceType::NetworkInterface, 'network.view', 'network.view', ['ip_address', 'mac_address', 'is_default']);
        $actions->registerType(ResourceType::PublicIp, 'network.view', 'network.view', ['ip_address', 'is_source_nat', 'is_static_nat']);
        $actions->registerType(ResourceType::FirewallRule, 'network.view', 'network.view', ['protocol', 'start_port', 'end_port', 'source_cidrs']);
        $actions->register(...NetworkAction::cases());
        foreach (NetworkProvisioners::all() as $provisioner) {
            $this->app->make(Provisioners::class)->register($provisioner);
        }
        foreach (['network.network.create', 'network.vpc.create', 'network.public_ip.allocate'] as $type) {
            $this->app->make(Operations::class)->register($type, NetworkOperationHandler::class);
        }
    }
}
