<?php

declare(strict_types=1);

use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;

/*
| Identities (ADR-0005): `staff` = Provider Admin (Filament), `portal` = Customer Portal and API (Sanctum).
| Both user tables are tenant-scoped, so lookups only ever find users of the hostname's tenant.
*/

return [

    'defaults' => [
        'guard' => 'staff',
        'passwords' => 'staff',
    ],

    'guards' => [
        'staff' => [
            'driver' => 'session',
            'provider' => 'staff_users',
        ],
        'portal' => [
            'driver' => 'session',
            'provider' => 'portal_users',
        ],
    ],

    'providers' => [
        // Laravel merges its default `web` guard and `users` provider into this file; point that provider
        // at staff too so the merged default never references a missing App\Models\User.
        'users' => [
            'driver' => 'eloquent',
            'model' => StaffUser::class,
        ],
        'staff_users' => [
            'driver' => 'eloquent',
            'model' => StaffUser::class,
        ],
        'portal_users' => [
            'driver' => 'eloquent',
            'model' => PortalUser::class,
        ],
    ],

    // Password reset is not enabled yet (needs its token table and tenant email setup).
    'passwords' => [
        'staff' => [
            'provider' => 'staff_users',
            'table' => 'staff_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
