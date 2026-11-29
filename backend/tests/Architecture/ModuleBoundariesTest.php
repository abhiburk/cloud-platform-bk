<?php

declare(strict_types=1);

/*
| Module rules (docs/MODULE_BOUNDARIES.md, ADR-0020 — same convention as CloudBill):
|  - every module directory is a known module with a layer;
|  - a module may reference another module only if that module is in a strictly lower layer;
|  - across modules only `Contracts` and `Domain\Events` are public (the Shared kernel is fully public).
| app/ (framework glue, Filament) and tests may use any module.
*/

/** Layer table from docs/MODULE_BOUNDARIES.md. Keep in sync with the document and config/modules.php. */
const MODULE_LAYERS = [
    'Shared' => 0,
    'Platform' => 1,
    'Licensing' => 1,
    'Customers' => 2,
    'Identity' => 3,
    'ProviderConnections' => 3,
    'Inventory' => 4,
    'Notifications' => 4,
    'Catalog' => 5,
    'Operations' => 5,
    'Billing' => 6,
    'Webhooks' => 6,
    'Usage' => 5,
    'Helpdesk' => 5,
    'Compute' => 6,
    'Storage' => 6,
    'Networking' => 6,
    'Orchestration' => 7,
    'Lifecycle' => 7,
    'Onboarding' => 7,
];

/** @return list<string> */
function moduleNames(): array
{
    return array_values(array_map('basename', glob(dirname(__DIR__, 2).'/modules/*', GLOB_ONLYDIR) ?: []));
}

/**
 * `Modules\<Module>\<path>` references in a module's PHP code, comments excluded.
 *
 * @return list<array{file: string, module: string, path: string}>
 */
function moduleReferences(string $module): array
{
    $references = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/modules/'.$module));

    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        // Source without comments; cheap enough for the default 128 MB memory limit.
        $code = php_strip_whitespace($file->getPathname());
        preg_match_all('/Modules\\\\(\w+)\\\\([\w\\\\]+)/', $code, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $references[] = ['file' => str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname()), 'module' => $match[1], 'path' => $match[2]];
        }
    }

    return $references;
}

it('only contains modules defined in the layer table', function (): void {
    expect(moduleNames())->each->toBeIn(array_keys(MODULE_LAYERS));
});

it('registers every module in config/modules.php', function (): void {
    $providers = (require dirname(__DIR__, 2).'/config/modules.php')['providers'];
    $registered = array_map(static fn (string $provider): string => explode('\\', $provider)[1], $providers);

    expect($registered)->toEqualCanonicalizing(moduleNames());
});

it('only depends on lower-layer modules, through their public namespaces', function (): void {
    $violations = [];

    foreach (moduleNames() as $module) {
        foreach (moduleReferences($module) as $reference) {
            $target = $reference['module'];
            if ($target === $module) {
                continue;
            }
            if (! array_key_exists($target, MODULE_LAYERS) || MODULE_LAYERS[$target] >= MODULE_LAYERS[$module]) {
                $violations[] = "{$reference['file']} references same/higher-layer module {$target}";

                continue;
            }
            $public = $target === 'Shared'
                || str_starts_with($reference['path'], 'Contracts\\')
                || str_starts_with($reference['path'], 'Domain\\Events\\');
            if (! $public) {
                $violations[] = "{$reference['file']} uses internal {$target}\\{$reference['path']}";
            }
        }
    }

    expect(array_values(array_unique($violations)))->toBe([]);
});

arch('app/ holds glue only, no business services')
    ->expect('App')
    ->not->toHaveSuffix('Service')
    ->not->toHaveSuffix('Action');
