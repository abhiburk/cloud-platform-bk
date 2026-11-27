<?php

declare(strict_types=1);

/*
| Module and layering rules (module-boundaries.md, coding-standards.md §1).
*/

arch('every PHP file declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('env() is only read in config files')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('business modules never depend on adapters (they use contracts)')
    ->expect('App\Modules')
    ->not->toUse('App\Adapters');

arch('the shared kernel does not depend on business modules')
    ->expect('App\Support')
    ->not->toUse('App\Modules');
