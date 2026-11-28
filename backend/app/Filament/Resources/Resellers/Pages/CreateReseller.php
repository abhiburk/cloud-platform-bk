<?php

declare(strict_types=1);

namespace App\Filament\Resources\Resellers\Pages;

use App\Filament\Resources\Resellers\ResellerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Application\Resellers;

final class CreateReseller extends CreateRecord
{
    protected static string $resource = ResellerResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(Resellers::class)->create($data);
    }
}
