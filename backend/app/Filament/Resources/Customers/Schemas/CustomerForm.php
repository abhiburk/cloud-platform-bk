<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Customers\Domain\Models\Customer;

final class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            Select::make('status')->options([Customer::STATUS_ACTIVE => 'Active', Customer::STATUS_SUSPENDED => 'Suspended'])
                ->default(Customer::STATUS_ACTIVE)->required()->selectablePlaceholder(false),
        ]);
    }
}
