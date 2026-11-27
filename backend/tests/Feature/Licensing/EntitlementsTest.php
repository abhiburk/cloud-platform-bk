<?php

declare(strict_types=1);

use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Application\StaffUsers;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Licensing\Domain\EntitlementLimitReached;
use Modules\Licensing\Infrastructure\DevelopmentEntitlements;
use Modules\Licensing\Infrastructure\LimitChecks;
use Modules\Licensing\Infrastructure\UnlicensedEntitlements;
use Modules\Licensing\LicensingServiceProvider;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Shared\Http\Problems\ProblemDetailsRenderer;
use Tests\Support\Fixtures;

/*
| Licence gate (ADR-0016, P-3): one interface; the development licence is never used in production.
*/

function rebindEntitlements(): Entitlements
{
    app()->forgetInstance(Entitlements::class);
    (new LicensingServiceProvider(app()))->register();

    return app(Entitlements::class);
}

it('uses the development licence locally when configured', function (): void {
    config(['cloud-platform.licensing.driver' => 'development']);

    expect(rebindEntitlements())->toBeInstanceOf(DevelopmentEntitlements::class);
});

it('never uses the development licence in production', function (): void {
    config(['cloud-platform.licensing.driver' => 'development']);
    app()->detectEnvironment(static fn (): string => 'production');

    expect(rebindEntitlements())->toBeInstanceOf(UnlicensedEntitlements::class);
});

it('blocks new users when the licence does not allow them, with a stable error code', function (): void {
    app()->instance(Entitlements::class, new UnlicensedEntitlements);

    expect(fn () => app(PortalUsers::class)->create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'long-enough-password']))
        ->toThrow(EntitlementLimitReached::class);

    $problem = (new ProblemDetailsRenderer)->render(EntitlementLimitReached::for('users', 0));
    expect($problem->getStatusCode())->toBe(403)->and($problem->getData(true)['code'])->toBe('entitlement_limit_reached');
});

it('enforces numeric limits', function (): void {
    $limited = new class implements Entitlements
    {
        use LimitChecks;

        public function allows(string $feature): bool
        {
            return true;
        }

        public function limit(string $name): ?int
        {
            return 2;
        }
    };

    $limited->ensureWithinLimit('users', 1);
    expect(fn () => $limited->ensureWithinLimit('users', 2))->toThrow(EntitlementLimitReached::class);
});

it('lets a fresh unlicensed installation create its first owner, and nothing beyond that', function (): void {
    app()->instance(Entitlements::class, new UnlicensedEntitlements);

    $this->artisan('cloud-platform:install', [
        '--name' => 'Fresh Cloud', '--domain' => 'fresh.test',
        '--owner-name' => 'Olga', '--owner-email' => 'olga@fresh.test', '--owner-password' => 'long-enough-password',
    ])->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Fresh Cloud')->firstOrFail();
    Fixtures::as($tenant, function (): void {
        expect(fn () => app(StaffUsers::class)->create(['name' => 'B', 'email' => 'b@fresh.test', 'password' => 'long-enough-password'], 'admin'))
            ->toThrow(EntitlementLimitReached::class);
    });
});
