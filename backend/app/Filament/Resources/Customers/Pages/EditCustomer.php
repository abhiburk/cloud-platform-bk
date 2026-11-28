<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Shared\Domain\Scalar;

final class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Customer $record */
        $customers = app(Customers::class);

        DB::transaction(static function () use ($record, $data, $customers): void {
            $customers->update($record, Scalar::map(Arr::only($data, Customer::PROFILE_FIELDS)));
            if (array_key_exists('reseller_id', $data) && auth('staff')->user()?->can('resellers.manage') === true) {
                $customers->assignReseller($record, Scalar::nullableString($data['reseller_id']));
            }
        });

        return $record;
    }
}
