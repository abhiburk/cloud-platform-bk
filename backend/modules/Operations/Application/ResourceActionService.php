<?php

declare(strict_types=1);

namespace Modules\Operations\Application;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\OperationSummary;
use Modules\Operations\Contracts\ResourceAction;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;

final class ResourceActionService implements ResourceActions
{
    /** Actions that remove a resource; blocked by delete protection for everyone, the system included. */
    public const DESTRUCTIVE = ['destroy', 'delete', 'release', 'remove'];

    /** @var array<string, array{view: string, staff: string, attributes: list<string>}> */
    private array $types = [];

    /** @var array<string, array<string, ResourceAction>> type => name => action */
    private array $actions = [];

    public function __construct(
        private readonly Operations $operations,
        private readonly ConnectionDirectory $connections,
    ) {}

    public function registerType(ResourceType $type, string $viewPermission, string $staffViewPermission, array $publicAttributes): void
    {
        $this->types[$type->value] = ['view' => $viewPermission, 'staff' => $staffViewPermission, 'attributes' => $publicAttributes];
    }

    public function register(ResourceAction ...$actions): void
    {
        foreach ($actions as $action) {
            $this->actions[$action->resourceType()->value][$action->name()] = $action;
            $this->operations->register($action->operationType(), $action->handler());
        }
    }

    public function types(): array
    {
        return array_values(array_map(static fn (string $t): ResourceType => ResourceType::from($t), array_keys($this->types)));
    }

    public function viewPermission(ResourceType $type, bool $staff): ?string
    {
        return $this->types[$type->value][$staff ? 'staff' : 'view'] ?? null;
    }

    public function publicAttributes(ResourceType $type): array
    {
        return $this->types[$type->value]['attributes'] ?? [];
    }

    public function actionsFor(ResourceType $type): array
    {
        return array_values($this->actions[$type->value] ?? []);
    }

    public function available(ResourceSummary $resource, Authorizable $user, bool $staff): array
    {
        if (! $staff && $resource->locked()) {
            return []; // suspended/terminated by the provider, or no longer managed: customers see no actions
        }
        $names = [];
        foreach ($this->actionsFor($resource->type) as $action) {
            if ($this->problem($resource, $action) === null && $this->permitted($resource, $action, $user, $staff)) {
                $names[] = $action->name();
            }
        }

        return $names;
    }

    public function request(ResourceSummary $resource, string $action, array $input, Authorizable $user, bool $staff): OperationSummary
    {
        $definition = $this->actions[$resource->type->value][$action] ?? null;
        if ($definition === null) {
            throw ValidationException::withMessages(['action' => "There is no action \"{$action}\" for this resource."]);
        }
        if (! $this->permitted($resource, $definition, $user, $staff)) {
            throw new AuthorizationException('You may not do this.');
        }
        if (! $staff && $resource->locked()) {
            throw new ActionNotAllowed($resource->serviceState === 'active'
                ? 'This resource is no longer managed here.'
                : "This resource is {$resource->serviceState} by your provider.");
        }

        $problem = $this->problem($resource, $definition);
        if ($problem instanceof CapabilityNotSupported || $problem instanceof ActionNotAllowed) {
            throw $problem;
        }

        $request = ['action' => $action, 'expect' => array_map(static fn (ResourceState $s): string => $s->value, $definition->expectedAfter()), ...$definition->prepare($resource, $input)];

        return $this->operations->request($definition->operationType(), $resource->connectionId, $resource->id, $request,
            $user instanceof Authenticatable ? $user : null);
    }

    public function requestAsSystem(ResourceSummary $resource, string $action, array $input, string $initiator): OperationSummary
    {
        $definition = $this->actions[$resource->type->value][$action]
            ?? throw new ActionNotAllowed("There is no action \"{$action}\" for this resource.");
        $problem = $this->problem($resource, $definition);
        if ($problem !== null) {
            throw $problem instanceof ActionNotAllowed ? $problem : new ActionNotAllowed($problem->getMessage());
        }

        $request = ['action' => $action, 'initiator' => $initiator, 'expect' => array_map(static fn (ResourceState $s): string => $s->value, $definition->expectedAfter()), ...$definition->prepare($resource, $input)];

        return $this->operations->request($definition->operationType(), $resource->connectionId, $resource->id, $request, null);
    }

    public function runnable(ResourceSummary $resource, string $action): bool
    {
        $definition = $this->actions[$resource->type->value][$action] ?? null;

        return $definition !== null && $this->problem($resource, $definition) === null;
    }

    public function create(string $operationType, string $handler, Capability $capability, string $staffPermission, string $connectionId, array $request, Authorizable $staff): OperationSummary
    {
        if (! $staff->can($staffPermission)) {
            throw new AuthorizationException('You may not do this.');
        }
        $connection = $this->connections->find($connectionId);
        if ($connection === null || ! $connection->acceptsWork) {
            throw new ActionNotAllowed("The provider connection is not available right now ({$connection?->status}).");
        }
        if (! $this->connections->supports($connectionId, $capability)) {
            throw CapabilityNotSupported::for($capability, $connection->name);
        }

        $this->operations->register($operationType, $handler);

        return $this->operations->request($operationType, $connectionId, null, $request, $staff instanceof Authenticatable ? $staff : null);
    }

    private function permitted(ResourceSummary $resource, ResourceAction $action, Authorizable $user, bool $staff): bool
    {
        if ($staff) {
            return $user->can($action->staffPermission());
        }

        return $action->portalPermission() !== null && $resource->customerId !== null
            && $user->can($action->portalPermission(), new CustomerRef($resource->customerId));
    }

    /** Why the action cannot run now, or null. */
    private function problem(ResourceSummary $resource, ResourceAction $action): CapabilityNotSupported|ActionNotAllowed|null
    {
        if ($resource->state === ResourceState::Deleted) {
            return new ActionNotAllowed('This resource no longer exists.');
        }

        $connection = $this->connections->find($resource->connectionId);
        if ($connection === null || ! $connection->acceptsWork) {
            return new ActionNotAllowed("The resource's provider connection is not available right now ({$connection?->status}).");
        }
        if (! $this->connections->supports($resource->connectionId, $action->capability())) {
            return CapabilityNotSupported::for($action->capability(), $connection->name);
        }

        $from = $action->allowedFrom($this->connections->constraints($resource->connectionId, $action->capability()));
        if (! in_array($resource->state, $from, true)) {
            return new ActionNotAllowed("Cannot {$action->name()} a resource that is {$resource->state->value}.");
        }
        if ($resource->terminationProtection && in_array($action->name(), self::DESTRUCTIVE, true)) {
            return new ActionNotAllowed('Delete protection is on for this resource; turn it off first.');
        }
        $reason = $action->unavailableReason($resource);

        return $reason === null ? null : new ActionNotAllowed($reason);
    }
}
