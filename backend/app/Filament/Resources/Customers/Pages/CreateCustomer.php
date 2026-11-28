<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Shared\Domain\Scalar;

final class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(Customers::class)->create(Scalar::map(Arr::only($data, Customer::PROFILE_FIELDS)), Scalar::nullableString($data['reseller_id'] ?? null));
    }
}
