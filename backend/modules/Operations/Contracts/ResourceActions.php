<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Registry and gatekeeper for actions on existing resources (current tenant). */
interface ResourceActions
{
    /**
     * Declares a resource type to the resource API: who may see it and which provider details customers see.
     *
     * @param  list<string>  $publicAttributes
     */
    public function registerType(ResourceType $type, string $viewPermission, string $staffViewPermission, array $publicAttributes): void;

    public function register(ResourceAction ...$actions): void;

    /** @return list<ResourceType> */
    public function types(): array;

    public function viewPermission(ResourceType $type, bool $staff): ?string;

    /** @return list<string> */
    public function publicAttributes(ResourceType $type): array;

    /** @return list<ResourceAction> every registered action for the type */
    public function actionsFor(ResourceType $type): array;

    /**
     * Names of the actions this user may run on the resource right now (capability, state, permission, connection).
     * Unsupported actions are never listed (ADR-0006).
     *
     * @return list<string>
     */
    public function available(ResourceSummary $resource, Authorizable $user, bool $staff): array;

    /**
     * Provider Admin creation of a new resource (Phase 9: billable creation is staff-only until orders, Phase 10):
     * checks permission, connection and capability, then queues the operation.
     *
     * @param  array<string, mixed>  $request
     * @param  class-string<OperationHandler>  $handler
     *
     * @throws AuthorizationException
     * @throws ActionNotAllowed
     */
    public function create(string $operationType, string $handler, Capability $capability, string $staffPermission, string $connectionId, array $request, Authorizable $staff): OperationSummary;

    /**
     * The system acting on its own (schedules, lifecycle transitions, reconciliation): no user permission and no
     * customer lock, but every capability/state/connection check and delete protection still apply.
     *
     * @param  array<string, mixed>  $input
     * @param  string  $initiator  e.g. "schedule:<id>", "lifecycle:<id>" — recorded on the operation
     *
     * @throws ActionNotAllowed
     * @throws OperationInProgress
     */
    public function requestAsSystem(ResourceSummary $resource, string $action, array $input, string $initiator): OperationSummary;

    /** Whether the action exists for the resource and could run now, ignoring who asks (used for schedules). */
    public function runnable(ResourceSummary $resource, string $action): bool;

    /**
     * Checks and queues the action; returns at once.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ActionNotAllowed
     * @throws OperationInProgress
     */
    public function request(ResourceSummary $resource, string $action, array $input, Authorizable $user, bool $staff): OperationSummary;
}
