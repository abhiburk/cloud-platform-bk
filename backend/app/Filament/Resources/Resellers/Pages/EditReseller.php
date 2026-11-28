<?php

declare(strict_types=1);

namespace App\Filament\Resources\Resellers\Pages;

use App\Filament\Resources\Resellers\ResellerResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Application\Resellers;
use Modules\Customers\Domain\Models\Reseller;

final class EditReseller extends EditRecord
{
    protected static string $resource = ResellerResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Reseller $record */
        app(Resellers::class)->update($record, $data);

        return $record;
    }
}
