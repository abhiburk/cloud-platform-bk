<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings\Pages;

use App\Filament\Resources\TechnicalOfferings\TechnicalOfferingResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\TechnicalOffering;

final class EditTechnicalOffering extends EditRecord
{
    protected static string $resource = TechnicalOfferingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('check_billing')->label('Check in CloudBill')->color('gray')->icon('heroicon-o-check-badge')
                ->visible(static fn (TechnicalOffering $record): bool => $record->billing_offering_code !== null && auth('staff')->user()?->can('billing.manage') === true)
                ->action(static function (TechnicalOffering $record): void {
                    try {
                        $offering = app(BillingIntegration::class)->checkOffering((string) $record->billing_offering_code);
                    } catch (BillingUnavailable $exception) {
                        Notification::make()->title('CloudBill is unavailable')->body($exception->getMessage())->danger()->send();

                        return;
                    }
                    $offering === null
                        ? Notification::make()->title("CloudBill has no offering {$record->billing_offering_code}")->danger()->persistent()->send()
                        : Notification::make()->title("Offering {$offering->code}: {$offering->status}".($offering->available ? '' : ' (not available for new subscriptions)'))
                            ->color($offering->available ? 'success' : 'warning')->send();
                }),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TechnicalOffering $record */
        app(Catalog::class)->updateOffering($record, $data);

        return $record;
    }
}
