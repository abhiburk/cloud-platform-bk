<?php

declare(strict_types=1);

use Modules\Identity\Domain\Models\StaffUser;

/*
| Identities (ADR-0005): `staff` = Provider Admin. Phase 2 adds the `portal` guard (portal_users),
| password reset brokers, MFA and roles (spatie/laravel-permission).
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
    ],

    // Password reset is not enabled until Phase 2 (needs its token table and the staff email setup).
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
