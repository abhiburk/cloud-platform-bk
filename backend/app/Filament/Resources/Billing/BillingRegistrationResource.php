<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing;

use App\Filament\Resources\Billing\Pages\ListBillingRegistrations;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Customers\Domain\Models\Customer;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Outbox\Outbox;
use UnitEnum;

/** Billing synchronisation per resource (Phase 14): registration, what billing was told and reported, errors. */
final class BillingRegistrationResource extends Resource
{
    protected static ?string $model = BillingRegistration::class;

    protected static ?string $slug = 'billing-registrations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Resource sync';

    protected static ?string $modelLabel = 'billing registration';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('billing.manage') === true;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('resource')->state(static fn (BillingRegistration $r): string => Scalar::string(InfraResource::query()->whereKey($r->resource_id)->value('name') ?? '—')),
                TextColumn::make('customer')->state(static fn (BillingRegistration $r): string => Scalar::string(Customer::query()->whereKey($r->customer_id)->value('name') ?? '—')),
                TextColumn::make('offering_code')->label('Billing offering')->placeholder('none'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'registered' => 'success', 'pending' => 'warning', default => 'danger',
                }),
                TextColumn::make('billing_state')->label('Billing told')->placeholder('—'),
                TextColumn::make('remote_status')->label('Billing reports')->placeholder('—'),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('last_error')->label('Problem')->placeholder('—')->wrap()->limit(160),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'registered' => 'Registered', 'failed' => 'Failed', 'out_of_sync' => 'Out of sync'])])
            ->recordActions([
                Action::make('retry')->label('Retry')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(static fn (BillingRegistration $r): bool => in_array($r->status, ['pending', 'failed', 'out_of_sync'], true))
                    ->requiresConfirmation()
                    ->modalDescription(static fn (BillingRegistration $r): string => $r->status === 'out_of_sync'
                        ? 'Billing refused a state change for this resource. Fix the cause in billing first; the next sync sends the current state again.'
                        : 'Sends the registration again. It is idempotent: billing never registers a resource twice.')
                    ->action(static function (BillingRegistration $r): void {
                        if ($r->status === 'out_of_sync') {
                            $r->forceFill(['status' => 'registered', 'last_error' => null])->save();
                        } else {
                            $r->forceFill(['status' => 'pending'])->save();
                            app(Outbox::class)->record('billing.register_resource', 'billing_registration', $r->id, "register:{$r->resource_id}:manual:".now()->getTimestamp(), ['registration_id' => $r->id]);
                        }
                        Notification::make()->title('Queued again')->success()->send();
                    }),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingRegistrations::route('/')];
    }
}
