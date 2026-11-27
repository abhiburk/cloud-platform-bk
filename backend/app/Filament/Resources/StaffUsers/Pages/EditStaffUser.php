<?php

declare(strict_types=1);

namespace App\Filament\Resources\StaffUsers\Pages;

use App\Filament\Resources\StaffUsers\StaffUserResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Domain\Scalar;

final class EditStaffUser extends EditRecord
{
    protected static string $resource = StaffUserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StaffUser $record */
        $record = $this->getRecord();

        return [...$data, 'role' => app(StaffUsers::class)->role($record)];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StaffUser $record */
        $service = app(StaffUsers::class);

        DB::transaction(static function () use ($record, $data, $service): void {
            $record->forceFill(['name' => Scalar::string($data['name'] ?? $record->name)])->save();

            $role = Scalar::string($data['role'] ?? null);
            if ($role !== $service->role($record)) {
                $service->changeRole($record, $role);
            }

            $status = Scalar::string($data['status'] ?? $record->status);
            if ($status !== $record->status) {
                $service->setStatus($record, $status);
            }
        });

        return $record;
    }
}
