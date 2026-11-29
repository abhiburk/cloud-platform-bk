<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk\Pages;

use App\Filament\Resources\Helpdesk\SlaPolicyResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Modules\Helpdesk\Domain\Models\HelpdeskSettings;
use Modules\Shared\Domain\Scalar;

final class ManageSlaPolicys extends ManageRecords
{
    protected static string $resource = SlaPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('hours')->label('Business hours')->icon('heroicon-o-calendar-days')->color('gray')
                ->modalDescription('Used by SLA policies that count business hours only, and for the reopen and auto-close windows.')
                ->fillForm(static fn (): array => HelpdeskSettings::current()->only(['timezone', 'business_days', 'business_start', 'business_end', 'reopen_days', 'auto_close_days']))
                ->schema([
                    Select::make('timezone')->options(static fn (): array => array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()))->searchable()->required(),
                    CheckboxList::make('business_days')->options([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])->columns(7)->required(),
                    TimePicker::make('business_start')->seconds(false)->required(),
                    TimePicker::make('business_end')->seconds(false)->required()->after('business_start'),
                    TextInput::make('reopen_days')->label('Customers may reopen closed tickets for (days)')->numeric()->minValue(0)->maxValue(365)->required(),
                    TextInput::make('auto_close_days')->label('Close resolved tickets after (days)')->numeric()->minValue(1)->maxValue(365)->required(),
                ])
                ->action(static function (array $data): void {
                    $settings = HelpdeskSettings::current();
                    $settings->fill([
                        'timezone' => Scalar::string($data['timezone'] ?? 'UTC'), 'business_days' => array_map('intval', Scalar::strings(is_array($data['business_days'] ?? null) ? $data['business_days'] : [])),
                        'business_start' => substr(Scalar::string($data['business_start'] ?? '09:00'), 0, 5), 'business_end' => substr(Scalar::string($data['business_end'] ?? '18:00'), 0, 5),
                        'reopen_days' => Scalar::int($data['reopen_days'] ?? 7), 'auto_close_days' => Scalar::int($data['auto_close_days'] ?? 5),
                    ])->save();
                    Notification::make()->title('Business hours saved')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
