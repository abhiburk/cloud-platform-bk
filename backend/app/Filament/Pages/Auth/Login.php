<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;

/** Staff sign-in: emails are stored lower-case, and disabled staff cannot sign in. */
final class Login extends BaseLogin
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(array $data): array
    {
        $email = $data['email'] ?? '';

        return [
            'email' => mb_strtolower(trim(is_string($email) ? $email : '')),
            'password' => $data['password'] ?? '',
            'status' => 'active',
        ];
    }
}
