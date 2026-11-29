<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Modules\Identity\Application\Sessions;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Domain\Scalar;

/** The signed-in staff member's own sessions; end any other one (Phase 20). */
final class MySessions extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'My sessions';

    protected static ?string $slug = 'my-sessions';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect(app(Sessions::class)->list('staff', $this->staff()->id, session()->getId()))->keyBy('id')->all())
            ->columns([
                TextColumn::make('user_agent')->label('Browser')->wrap()->description(static fn (array $record): string => ($record['current'] ? 'This session · ' : '').Scalar::string($record['ip'] ?? '')),
                TextColumn::make('last_seen_at')->label('Last active')->since(),
                TextColumn::make('created_at')->label('Signed in')->dateTime(),
            ])
            ->headerActions([
                Action::make('others')->label('End all other sessions')->color('danger')->requiresConfirmation()
                    ->action(function (): void {
                        $count = app(Sessions::class)->revoke('staff', $this->staff()->id, null, session()->getId(), $this->staff());
                        Notification::make()->title("{$count} session(s) ended")->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('end')->label('End')->color('danger')->visible(static fn (array $record): bool => ! $record['current'])->requiresConfirmation()
                    ->action(function (array $record): void {
                        app(Sessions::class)->revoke('staff', $this->staff()->id, Scalar::string($record['id']), session()->getId(), $this->staff());
                        Notification::make()->title('Session ended')->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    private function staff(): StaffUser
    {
        $user = auth('staff')->user();

        return $user instanceof StaffUser ? $user : abort(403);
    }
}
