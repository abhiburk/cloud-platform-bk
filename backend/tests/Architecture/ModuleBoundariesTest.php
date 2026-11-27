<?php

declare(strict_types=1);

/*
| Module rules (docs/MODULE_BOUNDARIES.md, ADR-0020 — same convention as CloudBill):
| a module's internals (Domain models, Application, Infrastructure, Http, Console) are used only by the module itself,
| the application glue in app/ (providers, Filament) and tests. Other modules use its Contracts and Domain events.
| The Shared kernel is the exception: every module may use it, and it depends on no business module.
*/

$modules = array_values(array_diff(array_map('basename', glob(__DIR__.'/../../modules/*', GLOB_ONLYDIR) ?: []), ['Shared']));

foreach ($modules as $module) {
    foreach (['Application', 'Infrastructure', 'Http', 'Console', 'Domain\Models'] as $layer) {
        arch("{$module}\\{$layer} is internal to the {$module} module")
            ->expect("Modules\\{$module}\\{$layer}")
            ->toOnlyBeUsedIn(["Modules\\{$module}", 'App', 'Database', 'Tests']);
    }
}

arch('the Shared kernel depends on no business module')
    ->expect('Modules\Shared')
    ->not->toUse(array_map(static fn (string $module): string => "Modules\\{$module}", $modules));

arch('business code is not in app/ (glue only)')
    ->expect('App')
    ->not->toHaveSuffix('Service')
    ->not->toHaveSuffix('Action');
