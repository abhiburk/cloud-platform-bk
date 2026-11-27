<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\Pages;

use App\Filament\Resources\PortalUsers\PortalUserResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Domain\Scalar;

final class EditPortalUser extends EditRecord
{
    protected static string $resource = PortalUserResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PortalUser $record */
        DB::transaction(static function () use ($record, $data): void {
            $record->forceFill(['name' => Scalar::string($data['name'] ?? $record->name)])->save();

            $status = Scalar::string($data['status'] ?? $record->status);
            if ($status !== $record->status) {
                app(PortalUsers::class)->setStatus($record, $status);
            }
        });

        return $record;
    }
}
