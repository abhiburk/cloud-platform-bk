<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use UnitEnum;

/**
 * Permission review (Phase 20): what every role may do, who holds which staff role (with MFA and sessions), and all
 * customer API keys with their scope — revocable here.
 */
final class PermissionReview extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Access';

    protected static ?string $navigationLabel = 'Permission review';

    protected static ?string $title = 'Permission review';

    protected static ?string $slug = 'permission-review';

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('staff.view') === true;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Staff')->description('Roles, two-step verification and active sessions of everyone with Provider Admin access.')->collapsible()
                ->schema([Text::make(new HtmlString($this->staffTable()))]),
            Section::make('Staff roles')->collapsed()->schema([Text::make(new HtmlString(self::matrix(PermissionCatalog::STAFF_ROLES, PermissionCatalog::STAFF_PERMISSIONS)))]),
            Section::make('Customer roles')->collapsed()->schema([Text::make(new HtmlString(self::matrix(PermissionCatalog::PORTAL_ROLES, PermissionCatalog::PORTAL_PERMISSIONS)))]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Customer API keys')
            ->description('Keys act for one customer with the permissions shown; only a hash is stored.')
            ->query(PersonalAccessToken::query()->where('tokenable_type', (new PortalUser)->getMorphClass())
                ->whereIn('tokenable_id', PortalUser::query()->select('id'))
                ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', Date::now())))
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('owner')->state(static fn (PersonalAccessToken $t): string => Scalar::string(PortalUser::query()->whereKey($t->tokenable_id)->value('email') ?? '—')),
                TextColumn::make('customer')->state(static function (PersonalAccessToken $t): string {
                    $scope = current(array_filter(Scalar::strings(is_array($t->abilities) ? $t->abilities : []), static fn (string $a): bool => str_starts_with($a, 'customer:')));

                    return $scope === false ? 'all (legacy key)' : Scalar::string(DB::table('customers')->where('id', substr($scope, 9))->value('name') ?? substr($scope, 9));
                }),
                TextColumn::make('abilities')->label('Permissions')->wrap()
                    ->state(static fn (PersonalAccessToken $t): string => implode(', ', array_filter(Scalar::strings(is_array($t->abilities) ? $t->abilities : []), static fn (string $a): bool => ! str_contains($a, ':')))),
                TextColumn::make('last_used_at')->since()->placeholder('never'),
                TextColumn::make('expires_at')->dateTime()->placeholder('never'),
            ])
            ->recordActions([
                Action::make('revoke')->label('Revoke')->color('danger')->icon(Heroicon::OutlinedNoSymbol)->requiresConfirmation()
                    ->visible(static fn (): bool => auth('staff')->user()?->can('portal_users.manage') === true)
                    ->action(static function (PersonalAccessToken $t): void {
                        $t->delete();
                        app(Audit::class)->record('security.api_key_revoked', null, ['key_id' => $t->id, 'by' => 'staff'], auth('staff')->user());
                        Notification::make()->title('Key revoked')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No active API keys');
    }

    private function staffTable(): string
    {
        $rows = '';
        $sessions = DB::table('user_sessions')->where('guard', 'staff')->whereNull('revoked_at')->where('last_seen_at', '>=', Date::now()->subDay())
            ->selectRaw('user_id, count(*) AS n')->groupBy('user_id')->pluck('n', 'user_id');
        foreach (StaffUser::query()->orderBy('name')->get() as $u) {
            $roles = implode(', ', Scalar::strings($u->getRoleNames()));
            $rows .= '<tr><td>'.e($u->name).'<br><small>'.e($u->email).'</small></td><td>'.e($roles ?: '—').'</td><td>'.e($u->status).'</td><td>'
                .($u->mfa_enabled_at !== null ? '✓ on' : '<strong style="color:#dc2626">off</strong>').'</td><td>'.e((string) Scalar::int($sessions[$u->id] ?? 0)).'</td></tr>';
        }

        return '<table style="width:100%;font-size:13px" cellpadding="6"><thead><tr style="text-align:left"><th>Staff</th><th>Roles</th><th>Status</th><th>Two-step</th><th>Sessions (24 h)</th></tr></thead><tbody>'.$rows.'</tbody></table>';
    }

    /**
     * @param  array<string, list<string>>  $roles
     * @param  array<string, string>  $permissions
     */
    private static function matrix(array $roles, array $permissions): string
    {
        $head = '<th style="text-align:left">Permission</th>'.implode('', array_map(static fn (string $r): string => '<th>'.e(str_replace('_', ' ', $r)).'</th>', array_keys($roles)));
        $body = '';
        foreach ($permissions as $permission => $description) {
            $body .= '<tr><td><code>'.e($permission).'</code><br><small>'.e($description).'</small></td>'
                .implode('', array_map(static fn (array $grants): string => '<td style="text-align:center">'.(in_array($permission, $grants, true) ? '✓' : '').'</td>', $roles)).'</tr>';
        }

        return '<table style="width:100%;font-size:12px" cellpadding="4"><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>';
    }
}
