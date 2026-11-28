<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\Pages;

use App\Filament\Resources\PortalUsers\PortalUserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Identity\Application\PortalAccounts;
use Modules\Identity\Application\PortalUsers;
use Modules\Shared\Domain\Scalar;

final class CreatePortalUser extends CreateRecord
{
    protected static string $resource = PortalUserResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $invite = ($data['send_invitation'] ?? false) === true;
        $user = app(PortalUsers::class)->create([
            'name' => Scalar::string($data['name'] ?? null),
            'email' => Scalar::string($data['email'] ?? null),
            // Invited users choose their own password; until then the account has an unknowable one.
            'password' => $invite ? Str::random(64) : Scalar::string($data['password'] ?? null),
        ]);
        if ($invite) {
            app(PortalAccounts::class)->invite($user, auth('staff')->user());
        }

        return $user;
    }
}
