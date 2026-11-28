<?php

declare(strict_types=1);

namespace Modules\Networking\Application;

use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\Provisioning\OwnedResources;
use Modules\Operations\Contracts\Provisioning\Provisioner;
use Modules\Operations\Contracts\Provisioning\ProvisioningPlan;
use Modules\Operations\Contracts\Provisioning\ProvisioningRequest;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Networks, VPCs and public IPs from catalog offerings (Phase 10).
 *  - network: optional `vpc_id` (+ `gateway`, `netmask`) for a VPC tier;
 *  - vpc: `cidr`;
 *  - public_ip: `target_id` (one of the customer's networks or VPCs).
 */
final readonly class NetworkProvisioners implements Provisioner
{
    public function __construct(private string $category) {}

    /** @return list<self> */
    public static function all(): array
    {
        return [new self('network'), new self('vpc'), new self('public_ip')];
    }

    public function category(): string
    {
        return $this->category;
    }

    public function resourceType(): ResourceType
    {
        return match ($this->category) {
            'vpc' => ResourceType::Vpc,
            'public_ip' => ResourceType::PublicIp,
            default => ResourceType::Network,
        };
    }

    public function capability(): Capability
    {
        return match ($this->category) {
            'vpc' => Capability::NetworkVpc,
            'public_ip' => Capability::NetworkPublicIps,
            default => Capability::NetworkNetworks,
        };
    }

    public function plan(ProvisioningRequest $request): ProvisioningPlan
    {
        $p = $request->parameters;

        return match ($this->category) {
            'vpc' => new ProvisioningPlan('network.vpc.create', NetworkOperationHandler::class, [
                ...OwnedResources::base($request, ResourceType::Vpc->value, ['name' => $request->name]),
                'name' => $request->name,
                'cidr' => self::cidr($p['cidr'] ?? null),
            ]),
            'public_ip' => $this->ip($request, OwnedResources::require($request, $p['target_id'] ?? null, [ResourceType::Network, ResourceType::Vpc], 'parameters.target_id')),
            default => $this->network($request),
        };
    }

    private function network(ProvisioningRequest $request): ProvisioningPlan
    {
        $p = $request->parameters;
        if ($request->providerItemExternalId === null) {
            throw ValidationException::withMessages(['offering_id' => 'The offering has no network offering at this location.']);
        }
        $vpc = isset($p['vpc_id']) ? OwnedResources::require($request, $p['vpc_id'], [ResourceType::Vpc], 'parameters.vpc_id') : null;
        foreach (['gateway', 'netmask'] as $field) {
            if ($vpc !== null && (! is_string($p[$field] ?? null) || filter_var($p[$field], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false)) {
                throw ValidationException::withMessages(["parameters.{$field}" => "A VPC tier needs its {$field} (IPv4)."]);
            }
        }

        return new ProvisioningPlan('network.network.create', NetworkOperationHandler::class, [
            ...OwnedResources::base($request, ResourceType::Network->value, ['name' => $request->name]),
            'name' => $request->name,
            'network_offering_id' => $request->providerItemExternalId,
            'vpc_external_id' => $vpc?->externalId,
            'gateway' => $vpc === null ? null : $p['gateway'],
            'netmask' => $vpc === null ? null : $p['netmask'],
        ]);
    }

    private function ip(ProvisioningRequest $request, ResourceSummary $target): ProvisioningPlan
    {
        // A new IP has no name of its own; an unknown outcome is not matched (the next sync finds it).
        return new ProvisioningPlan('network.public_ip.allocate', NetworkOperationHandler::class, [
            ...OwnedResources::base($request, ResourceType::PublicIp->value, []),
            'network_external_id' => $target->type === ResourceType::Network ? $target->externalId : null,
            'vpc_external_id' => $target->type === ResourceType::Vpc ? $target->externalId : null,
        ]);
    }

    private static function cidr(mixed $cidr): string
    {
        if (! is_string($cidr) || preg_match('#^((25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(25[0-5]|2[0-4]\d|1?\d?\d)/(\d|[12]\d|3[0-2])$#', $cidr) !== 1) {
            throw ValidationException::withMessages(['parameters.cidr' => 'Enter an IPv4 CIDR block, e.g. 10.10.0.0/16.']);
        }

        return $cidr;
    }
}
