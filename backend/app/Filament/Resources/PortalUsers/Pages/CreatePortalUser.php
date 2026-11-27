<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\Pages;

use App\Filament\Resources\PortalUsers\PortalUserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Application\PortalUsers;
use Modules\Shared\Domain\Scalar;

final class CreatePortalUser extends CreateRecord
{
    protected static string $resource = PortalUserResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(PortalUsers::class)->create([
            'name' => Scalar::string($data['name'] ?? null),
            'email' => Scalar::string($data['email'] ?? null),
            'password' => Scalar::string($data['password'] ?? null),
        ]);
    }
}
