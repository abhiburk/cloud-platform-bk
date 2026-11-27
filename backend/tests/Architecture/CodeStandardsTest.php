<?php

declare(strict_types=1);

/*
| Code standards (docs/CODING_STANDARDS.md).
*/

arch('every PHP file declares strict types')
    ->expect(['App', 'Modules'])
    ->toUseStrictTypes();

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('env() is only read in config files')
    ->expect('env')
    ->not->toBeUsedIn(['App', 'Modules']);
