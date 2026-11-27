<?php

declare(strict_types=1);

namespace App\Filament\Resources\StaffUsers\Pages;

use App\Filament\Resources\StaffUsers\StaffUserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Application\StaffUsers;
use Modules\Shared\Domain\Scalar;

final class CreateStaffUser extends CreateRecord
{
    protected static string $resource = StaffUserResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(StaffUsers::class)->create(
            ['name' => Scalar::string($data['name'] ?? null), 'email' => Scalar::string($data['email'] ?? null), 'password' => Scalar::string($data['password'] ?? null)],
            Scalar::string($data['role'] ?? null),
        );
    }
}
