<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Application\BrandingService;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Platform\Domain\Branding\BrandingOptions;
use Modules\Platform\Domain\Models\TenantAsset;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Portal branding and settings (Phase 16, WHITE_LABEL_AND_TENANT_BRANDING.md): a closed set of values on top of
 * shadcn-vue's default theme. Nothing here is CSS, HTML or script.
 *
 * @property-read Schema $form
 */
final class Branding extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Portal branding';

    protected static ?string $title = 'Portal branding';

    protected static ?string $slug = 'branding';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('branding.manage') === true;
    }

    public function mount(): void
    {
        $b = app(BrandingService::class)->current();
        $this->form->fill($b->only(['portal_name', 'short_name', 'base_color', 'primary_color', 'radius', 'font', 'theme_mode', 'allow_mode_switch',
            'login_variant', 'login_headline', 'login_subtext', 'support_email', 'support_phone', 'support_hours', 'support_url', 'status_url',
            'terms_url', 'privacy_url', 'aup_url', 'legal_name', 'legal_address']) + [
                'navigation' => self::labelled(BrandingOptions::ordered($b->navigation, BrandingOptions::SECTIONS), BrandingOptions::SECTIONS),
                'dashboard' => self::labelled(BrandingOptions::ordered($b->dashboard, BrandingOptions::WIDGETS), BrandingOptions::WIDGETS),
            ]);
    }

    public function getSubheading(): string
    {
        return 'Changes apply to the customer portal on all of this tenant\'s domains as soon as they are saved. Defaults are shadcn-vue\'s Neutral theme.';
    }

    public function form(Schema $schema): Schema
    {
        $toggles = static fn (string $name, string $help): Repeater => Repeater::make($name)->hiddenLabel()->helperText($help)
            ->schema([Hidden::make('key'), Hidden::make('label'), Toggle::make('visible')->label(static fn (Get $get): string => Scalar::string($get('label')))->inline()])
            ->addable(false)->deletable(false)->reorderable()->reorderableWithDragAndDrop()->defaultItems(0)
            ->itemLabel(static fn (array $state): string => Scalar::string($state['label'] ?? $state['key'] ?? ''))->collapsible(false);
        $image = static fn (string $kind, string $help): FileUpload => FileUpload::make("uploads.{$kind}")->label(BrandingOptions::ASSETS[$kind])->helperText($help)
            ->disk('local')->directory('branding-uploads')->visibility('private')->maxSize(2048)
            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'])->dehydrated(true);

        return $schema->statePath('data')->components([
            Section::make('Identity')->columns(2)->schema([
                TextInput::make('portal_name')->label('Portal name')->maxLength(60)->placeholder('The tenant name'),
                TextInput::make('short_name')->label('Short name')->maxLength(20),
            ]),
            Section::make('Theme')->description('shadcn-vue theme settings. The primary colour is checked for contrast; dark mode gets a lighter variant automatically.')->columns(3)->schema([
                Select::make('base_color')->label('Base colour')->options(BrandingOptions::BASE_COLORS)->required()->selectablePlaceholder(false),
                ColorPicker::make('primary_color')->label('Primary colour')->hex()->helperText('Leave empty for the base colour\'s own primary.'),
                Select::make('radius')->options(BrandingOptions::RADII)->required()->selectablePlaceholder(false),
                Select::make('font')->options(BrandingOptions::FONTS)->required()->selectablePlaceholder(false),
                Select::make('theme_mode')->label('Theme')->options(BrandingOptions::THEME_MODES)->required()->selectablePlaceholder(false),
                Toggle::make('allow_mode_switch')->label('Users may switch light/dark')->inline(false),
            ]),
            Section::make('Sign-in page')->columns(2)->schema([
                Select::make('login_variant')->label('Layout')->options(BrandingOptions::LOGIN_VARIANTS)->required()->selectablePlaceholder(false),
                TextInput::make('login_headline')->label('Headline')->maxLength(120),
                Textarea::make('login_subtext')->label('Text')->maxLength(300)->rows(2)->columnSpanFull(),
            ]),
            Section::make('Images')->description('PNG, JPEG, WebP or ICO up to 2 MB. Images are re-encoded; SVG is not accepted.')->columns(2)->schema([
                $image('logo_light', 'Shown in the sidebar and on the sign-in page.'),
                $image('logo_dark', 'For dark mode; the light logo is used when empty.'),
                $image('favicon', 'Square, at least 64 × 64 px.'),
                $image('login_image', 'Side image of the two-column sign-in layouts.'),
                Toggle::make('remove_assets')->label('Remove all uploaded images')->helperText('Back to the installation defaults.')
                    ->visible(static fn (): bool => TenantAsset::query()->exists())->columnSpanFull(),
            ]),
            Section::make('Navigation')->description('Order and show or hide portal sections. Hiding a section does not change what customers are allowed to do.')
                ->schema([$toggles('navigation', 'Drag to reorder.')]),
            Section::make('Dashboard')->schema([$toggles('dashboard', 'Widgets on the customer dashboard, in this order.')]),
            Section::make('Support and contact')->columns(2)->schema([
                TextInput::make('support_email')->email()->maxLength(254),
                TextInput::make('support_phone')->tel()->maxLength(40),
                TextInput::make('support_hours')->maxLength(120)->placeholder('Mon–Fri 09:00–18:00 IST'),
                TextInput::make('support_url')->label('Support site')->url()->maxLength(500)->placeholder('https://'),
                TextInput::make('status_url')->label('Status page')->url()->maxLength(500)->placeholder('https://'),
            ]),
            Section::make('Legal')->columns(2)->schema([
                TextInput::make('legal_name')->label('Company legal name')->maxLength(200),
                TextInput::make('terms_url')->label('Terms of service')->url()->maxLength(500)->placeholder('https://'),
                TextInput::make('privacy_url')->label('Privacy policy')->url()->maxLength(500)->placeholder('https://'),
                TextInput::make('aup_url')->label('Acceptable use policy')->url()->maxLength(500)->placeholder('https://'),
                Textarea::make('legal_address')->label('Registered address')->maxLength(500)->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')->footer([
                Actions::make([
                    Action::make('save')->label('Save and publish')->submit('save')->keyBindings(['mod+s']),
                    Action::make('open')->label('Open portal')->color('gray')->url(static fn (): string => app(PortalUrls::class)->to('/login'))->openUrlInNewTab(),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = Scalar::map($this->form->getState());
        $service = app(BrandingService::class);
        $actor = auth('staff')->user();
        try {
            $service->save($data, $actor);
            if (($data['remove_assets'] ?? false) === true) {
                foreach (array_keys(BrandingOptions::ASSETS) as $kind) {
                    $service->removeAsset($kind, $actor);
                }
            }
            foreach (Scalar::map($data['uploads'] ?? null) as $kind => $path) {
                $path = Scalar::string(is_array($path) ? reset($path) : $path);
                if ($path !== '' && Storage::disk('local')->exists($path)) {
                    try {
                        $service->storeAsset($kind, (string) Storage::disk('local')->get($path), $actor);
                    } finally {
                        Storage::disk('local')->delete($path);
                    }
                }
            }
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[str_starts_with($field, 'data.') ? $field : (isset(BrandingOptions::ASSETS[$field]) ? "data.uploads.{$field}" : "data.{$field}")] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->mount();
        Notification::make()->title('Branding published')->success()->send();
    }

    /**
     * @param  list<array{key: string, visible: bool}>  $items
     * @param  array<string, string>  $known
     * @return list<array{key: string, visible: bool, label: string}>
     */
    private static function labelled(array $items, array $known): array
    {
        $labelled = [];
        foreach ($items as $item) {
            $labelled[] = $item + ['label' => $known[$item['key']] ?? $item['key']];
        }

        return $labelled;
    }
}
