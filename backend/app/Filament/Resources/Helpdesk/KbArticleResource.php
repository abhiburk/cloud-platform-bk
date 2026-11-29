<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk;

use App\Filament\Resources\Helpdesk\Pages\ManageKbArticles;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Helpdesk\Application\KnowledgeBase;
use Modules\Helpdesk\Domain\Models\KbArticle;
use Modules\Helpdesk\Domain\Models\KbCategory;
use UnitEnum;

final class KbArticleResource extends Resource
{
    protected static ?string $model = KbArticle::class;

    protected static ?string $slug = 'kb-articles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $navigationLabel = 'Help articles';

    protected static ?int $navigationSort = 21;

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('support.settings') === true;
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(200),
            Select::make('category_id')->label('Category')->options(static fn (): array => KbCategory::query()->orderBy('sort')->pluck('name', 'id')->all()),
            Select::make('visibility')->required()->default('customers')->options(['public' => 'Everyone (also signed out)', 'customers' => 'Signed-in customers only']),
            Toggle::make('published')->default(false),
            RichEditor::make('body')->required()->columnSpanFull()->toolbarButtons(['bold', 'italic', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'undo', 'redo']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable(),
            TextColumn::make('visibility')->badge(),
            IconColumn::make('published')->boolean(),
            TextColumn::make('updated_at')->since(),
        ])->recordActions([EditAction::make()->mutateDataUsing(static fn (array $data, ?KbArticle $record = null): array => KbArticleResource::clean($data, $record)), DeleteAction::make()]);
    }

    /**
     * Articles are stored sanitised, with a unique slug.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function clean(array $data, ?KbArticle $record = null): array
    {
        $data['body'] = KnowledgeBase::sanitize(is_string($data['body'] ?? null) ? $data['body'] : '');
        $data['slug'] = KnowledgeBase::slug(is_string($data['title'] ?? null) ? $data['title'] : 'article', $record?->id);

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageKbArticles::route('/')];
    }
}
