<?php

declare(strict_types=1);

/*
| Provider independence (CLAUDE.md §4.2, ADR-0006): no provider-specific code outside its adapter.
| Adapters live in modules/ProviderConnections/Infrastructure/<Provider>/ (from Phase 4).
*/

const PROVIDER_NAMES = '/\b(cloudstack|openstack|vmware|proxmox|vsphere)\b/i';

it('keeps provider names out of contracts, domain and application code of every module', function (): void {
    $violations = [];
    $root = dirname(__DIR__, 2);
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/modules'));

    foreach ($iterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $path = str_replace($root.'/', '', $file->getPathname());
        // Only an adapter's own folder may name its provider.
        if (preg_match('#^modules/ProviderConnections/Infrastructure/[A-Z][A-Za-z]+/#', $path) === 1) {
            continue;
        }
        if (preg_match(PROVIDER_NAMES, php_strip_whitespace($file->getPathname())) === 1) {
            $violations[] = $path;
        }
    }

    expect($violations)->toBe([]);
});

arch('provider contracts do not depend on any implementation')
    ->expect('Modules\ProviderConnections\Contracts')
    ->not->toUse(['Modules\ProviderConnections\Infrastructure', 'Modules\ProviderConnections\Application', 'Modules\ProviderConnections\Domain']);
