<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations;

use App\Filament\Resources\Operations\Pages\ListAuditLogs;
use App\Filament\Resources\Operations\Pages\ViewAuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use UnitEnum;

/** The audit history: who did what to which object, when (read-only; sensitive values masked) (Phase 19). */
final class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-logs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Audit log';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', app(TenantContext::class)->tenantId());
    }

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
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
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('actor')->state(static fn (AuditLog $a): string => self::actor($a)),
                TextColumn::make('action')->badge()->color('gray')->searchable(),
                TextColumn::make('subject_type')->label('Object')->description(static fn (AuditLog $a): string => (string) $a->subject_id)->placeholder('—'),
                TextColumn::make('ip')->label('IP')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('area')->label('Area')->options(static fn (): array => DB::table('audit_logs')->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->selectRaw("split_part(action, '.', 1) AS area")->distinct()->orderBy('area')->pluck('area', 'area')->all())
                    ->query(static fn (Builder $q, array $data): Builder => filled($data['value'] ?? null) ? $q->where('action', 'like', Scalar::string($data['value']).'.%') : $q),
                SelectFilter::make('actor_type')->label('Actor')->options([StaffUser::class => 'Staff', PortalUser::class => 'Customer user', 'system' => 'System']),
                Filter::make('subject')->schema([TextInput::make('subject_id')->label('Object id')])
                    ->query(static fn (Builder $q, array $data): Builder => filled($data['subject_id'] ?? null) ? $q->where('subject_id', Scalar::string($data['subject_id'])) : $q),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->dateTime(), TextEntry::make('action'),
            TextEntry::make('actor')->state(static fn (AuditLog $a): string => self::actor($a)),
            TextEntry::make('subject_type')->label('Object')->placeholder('—'), TextEntry::make('subject_id')->label('Object id')->placeholder('—')->copyable(),
            TextEntry::make('ip')->placeholder('—'), TextEntry::make('request_id')->label('Request id')->placeholder('—')->copyable(),
            KeyValueEntry::make('changes')->columnSpanFull()->state(static fn (AuditLog $a): array => array_map(
                static fn (mixed $v): string => is_scalar($v) || $v === null ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_SLASHES),
                Redactor::data($a->changes ?? []),
            )),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/'), 'view' => ViewAuditLog::route('/{record}')];
    }

    private static function actor(AuditLog $a): string
    {
        [$name, $kind] = match ($a->actor_type) {
            StaffUser::class, 'staff_user' => [DB::table('staff_users')->where('id', $a->actor_id)->value('name'), 'staff'],
            PortalUser::class, 'portal_user' => [DB::table('portal_users')->where('id', $a->actor_id)->value('name'), 'customer user'],
            default => [null, $a->actor_type],
        };

        return is_string($name) ? "{$name} ({$kind})" : $kind;
    }
}
