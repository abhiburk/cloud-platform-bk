<?php

declare(strict_types=1);

namespace Modules\Networking\Domain;

use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Networking\Application\NetworkOperationHandler;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\ResourceAction;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Networking actions on existing resources (Phase 9): firewall rules on public IPs, network interfaces on machines,
 * deleting networks and VPCs, releasing IPs. Creating networks, VPCs and IPs is Provider Admin only (Phase 10 orders).
 */
enum NetworkAction: string implements ResourceAction
{
    case NetworkDelete = 'network.network.delete';
    case VpcDelete = 'network.vpc.delete';
    case IpRelease = 'network.public_ip.release';
    case IpAddFirewallRule = 'network.public_ip.add_firewall_rule';
    case RuleDelete = 'network.firewall_rule.delete';
    case InstanceAddNic = 'compute.instance.add_nic';
    case NicRemove = 'network.interface.remove';

    public function name(): string
    {
        return substr($this->value, strrpos($this->value, '.') + 1);
    }

    public function resourceType(): ResourceType
    {
        return ResourceType::from(substr($this->value, 0, strrpos($this->value, '.') ?: 0));
    }

    public function operationType(): string
    {
        return match ($this) {
            self::InstanceAddNic => 'network.interface.add',
            self::IpAddFirewallRule => 'network.firewall_rule.create',
            default => $this->value,
        };
    }

    public function capability(): Capability
    {
        return match ($this) {
            self::VpcDelete => Capability::NetworkVpc,
            self::IpRelease => Capability::NetworkPublicIps,
            self::IpAddFirewallRule, self::RuleDelete => Capability::NetworkFirewall,
            default => Capability::NetworkNetworks,
        };
    }

    public function allowedFrom(array $constraints): array
    {
        return match ($this) {
            self::InstanceAddNic => [ResourceState::Running, ResourceState::Stopped],
            self::NetworkDelete, self::VpcDelete => [ResourceState::Available, ResourceState::Stopped, ResourceState::Error],
            default => [ResourceState::Available],
        };
    }

    public function unavailableReason(ResourceSummary $resource): ?string
    {
        return match ($this) {
            self::IpRelease => ($resource->attributes['is_source_nat'] ?? false) === true ? 'The source NAT address of a network is released with the network.' : null,
            self::NicRemove => ($resource->attributes['is_default'] ?? false) === true ? 'The default network interface cannot be removed.' : null,
            self::IpAddFirewallRule => is_string($resource->attributes['vpc_id'] ?? null) && $resource->attributes['vpc_id'] !== ''
                && (app(ConnectionDirectory::class)->constraints($resource->connectionId, Capability::NetworkFirewall)['vpc'] ?? true) === false
                ? 'Addresses in a VPC are protected by network ACLs on this provider, not firewall rules.' : null,
            default => null,
        };
    }

    public function portalPermission(): string
    {
        return 'network.manage';
    }

    public function staffPermission(): string
    {
        return 'network.manage';
    }

    public function prepare(ResourceSummary $resource, array $input): array
    {
        return match ($this) {
            self::IpAddFirewallRule => self::rule($input),
            self::InstanceAddNic => self::nicOn($resource, is_string($input['network_id'] ?? null) ? $input['network_id'] : null),
            self::NicRemove => ['refresh' => 'parent_children:'.ResourceType::NetworkInterface->value],
            default => [],
        };
    }

    public function expectedAfter(): array
    {
        return in_array($this, [self::NetworkDelete, self::VpcDelete, self::IpRelease, self::RuleDelete], true) ? [ResourceState::Deleted, ResourceState::Deleting] : [];
    }

    public function handler(): string
    {
        return NetworkOperationHandler::class;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function rule(array $input): array
    {
        $protocol = is_string($input['protocol'] ?? null) ? $input['protocol'] : '';
        if (! in_array($protocol, ['tcp', 'udp', 'icmp'], true)) {
            throw ValidationException::withMessages(['protocol' => 'Choose tcp, udp or icmp.']);
        }
        $start = is_numeric($input['start_port'] ?? null) ? (int) $input['start_port'] : null;
        $end = is_numeric($input['end_port'] ?? null) ? (int) $input['end_port'] : $start;
        if ($protocol !== 'icmp' && ($start === null || $end === null || $start < 1 || $end > 65535 || $end < $start)) {
            throw ValidationException::withMessages(['start_port' => 'Enter a port or port range between 1 and 65535.']);
        }

        $cidrs = [];
        foreach (is_array($input['source_cidrs'] ?? null) && $input['source_cidrs'] !== [] ? $input['source_cidrs'] : ['0.0.0.0/0'] as $cidr) {
            if (! is_string($cidr) || ! self::validCidr($cidr)) {
                throw ValidationException::withMessages(['source_cidrs' => 'Enter sources as CIDR blocks, e.g. 203.0.113.0/24.']);
            }
            $cidrs[] = $cidr;
        }

        return [
            'protocol' => $protocol,
            'start_port' => $protocol === 'icmp' ? null : $start,
            'end_port' => $protocol === 'icmp' ? null : $end,
            'source_cidrs' => $cidrs,
            'result_type' => ResourceType::FirewallRule->value,
        ];
    }

    /** @return array<string, mixed> */
    private static function nicOn(ResourceSummary $machine, ?string $networkId): array
    {
        $directory = app(ResourceDirectory::class);
        $network = $networkId === null ? null : $directory->find($networkId);
        if ($network === null || $network->type !== ResourceType::Network || $network->customerId !== $machine->customerId
            || $network->connectionId !== $machine->connectionId || ($machine->zoneItemId !== null && $network->zoneItemId !== $machine->zoneItemId)) {
            throw ValidationException::withMessages(['network_id' => 'Choose one of your networks in the same location as the machine.']);
        }
        foreach ($directory->children($machine->id, ResourceType::NetworkInterface) as $nic) {
            if (($nic->attributes['network_id'] ?? null) === $network->externalId) {
                throw new ActionNotAllowed('The machine is already on this network.');
            }
        }

        return ['network_id' => $network->id, 'network_external_id' => $network->externalId, 'refresh' => 'children:'.ResourceType::NetworkInterface->value];
    }

    private static function validCidr(string $cidr): bool
    {
        [$ip, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($bits === null || ! ctype_digit($bits) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return (int) $bits <= (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 32 : 128);
    }
}
