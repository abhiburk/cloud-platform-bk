<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\Customers\Application\Customers;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Explicit customer ↔ provider account mapping (Phase 6), from discovered accounts only.
*/

beforeEach(function (): void {
    ProviderFixtures::install();
    FakeProviderAdapter::$inventory['https://mumbai.test'] = ['domain' => [
        new Item(Kind::Domain, 'dom-1', 'Customers', Status::Available),
    ]];
    $this->connection = ProviderFixtures::connection($this->tenant, 'Mumbai', 'https://mumbai.test');
    app(InventorySynchronizer::class)->run($this->connection->id);
    // Accounts are not a kind of the fake adapter's list; add discovered accounts the way a sync stores them.
    $domain = InventoryItem::query()->where('kind', 'domain')->firstOrFail();
    $this->account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'parent_id' => $domain->id, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $this->other = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-2', 'name' => 'initech',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
});

it('maps a discovered account to a customer with the provider ids', function (): void {
    $mapping = app(ProviderAccounts::class)->map($this->customer->id, $this->account->id);

    expect($mapping->external_account_id)->toBe('acc-1')->and($mapping->external_domain_id)->toBe('dom-1')
        ->and(AuditLog::query()->where('subject_id', $this->customer->id)->where('action', 'customer.provider_account_mapped')->exists())->toBeTrue();
});

it('never maps one account to two customers, nor two accounts on one connection to one customer', function (): void {
    app(ProviderAccounts::class)->map($this->customer->id, $this->account->id);
    $initech = Fixtures::customer($this->tenant, 'Initech');

    expect(fn () => app(ProviderAccounts::class)->map($initech->id, $this->account->id))->toThrow(ValidationException::class)
        ->and(fn () => app(ProviderAccounts::class)->map($this->customer->id, $this->other->id))->toThrow(ValidationException::class);
});

it('refuses removed accounts, non-account items and closed customers', function (): void {
    $this->account->forceFill(['removed_at' => now()])->save();
    $domain = InventoryItem::query()->where('kind', 'domain')->firstOrFail();
    $closed = Fixtures::customer($this->tenant, 'Gone');
    app(Customers::class)->setStatus($closed, 'closed', 'Left');

    expect(fn () => app(ProviderAccounts::class)->map($this->customer->id, $this->account->id))->toThrow(ValidationException::class)
        ->and(fn () => app(ProviderAccounts::class)->map($this->customer->id, $domain->id))->toThrow(ValidationException::class)
        ->and(fn () => app(ProviderAccounts::class)->map($closed->id, $this->other->id))->toThrow(ValidationException::class);
});

it('cannot map across tenants', function (): void {
    $foreignCustomer = Fixtures::customer(Fixtures::tenant('other.test', 'Other'), 'Foreign');

    expect(fn () => app(ProviderAccounts::class)->map($foreignCustomer->id, $this->account->id))->toThrow(ValidationException::class);
});

it('unmaps with history', function (): void {
    $mapping = app(ProviderAccounts::class)->map($this->customer->id, $this->account->id);
    app(ProviderAccounts::class)->unmap($mapping);

    expect(AuditLog::query()->where('subject_id', $this->customer->id)->where('action', 'customer.provider_account_unmapped')->exists())->toBeTrue()
        ->and(app(ProviderAccounts::class)->map($this->customer->id, $this->account->id)->id)->not->toBe($mapping->id);
});
