<?php

declare(strict_types=1);

use Modules\Identity\IdentityServiceProvider;
use Modules\Shared\SharedServiceProvider;

/*
| Business modules (ADR-0001, ADR-0020). Order follows the dependency layers in docs/MODULE_BOUNDARIES.md.
*/

return [

    'providers' => [
        SharedServiceProvider::class,
        IdentityServiceProvider::class,
    ],

];
