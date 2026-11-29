<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notifications;

use App\Filament\Resources\Notifications\Pages\CreateAnnouncement;
use App\Filament\Resources\Notifications\Pages\ListAnnouncements;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Domain\Models\Customer;
use Modules\Notifications\Application\Announcements;
use Modules\Notifications\Domain\Models\Announcement;
use UnitEnum;

/** Operational announcements to customers (maintenance, incidents): portal notification and email (Phase 17). */
final class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static ?string $slug = 'announcements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'Announcements';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('notifications.manage') === true;
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Announcement && $record->status === 'draft' && self::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(150),
            Textarea::make('message')->required()->maxLength(5000)->rows(6)->helperText('Plain text; shown in the portal and in the email.'),
            Radio::make('audience')->options(['all' => 'All active customers', 'customers' => 'Selected customers'])->default('all')->required()->live(),
            Select::make('customer_ids')->label('Customers')->multiple()->searchable()
                ->options(static fn (): array => Customer::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())
                ->visible(static fn (Get $get): bool => $get('audience') === 'customers')->required(static fn (Get $get): bool => $get('audience') === 'customers'),
            Toggle::make('send_email')->label('Also send by email')->default(true)->helperText('Users who switched announcement emails off only see it in the portal.'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('title')->weight('medium'),
                TextColumn::make('audience')->badge()->color('gray'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'sent' => 'success', 'sending' => 'info', default => 'gray',
                }),
                TextColumn::make('recipients')->label('Customers')->numeric(),
                TextColumn::make('sent_at')->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('send')->label('Send')->icon(Heroicon::OutlinedPaperAirplane)->color('primary')
                    ->visible(static fn (Announcement $record): bool => $record->status === 'draft')
                    ->requiresConfirmation()->modalDescription('Customers are notified now. This cannot be undone.')
                    ->action(static function (Announcement $record): void {
                        app(Announcements::class)->send($record, auth('staff')->user());
                        Notification::make()->title('Announcement is being sent')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAnnouncements::route('/'), 'create' => CreateAnnouncement::route('/create')];
    }
}
