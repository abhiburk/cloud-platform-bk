<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Modules\Notifications\Application\EmailTemplates as Templates;
use Modules\Notifications\Domain\Models\EmailTemplate;
use Modules\Notifications\Domain\TemplateCatalog;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Email templates (Phase 17): every customer email the platform sends, editable per tenant. Only approved
 * `{{ variable }}` placeholders; HTML is sanitised; nothing is executed. Billing's own emails are not here.
 */
final class EmailTemplates extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Email templates';

    protected static ?string $title = 'Email templates';

    protected static ?string $slug = 'email-templates';

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('notifications.manage') === true;
    }

    public function getSubheading(): string
    {
        return 'Customer emails in your portal branding. Invoices, payment and dunning emails come from billing and are delivered in the same branding.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(static function (): array {
                $custom = EmailTemplate::query()->get()->keyBy('key');
                $rows = [];
                foreach (TemplateCatalog::all() as $key => $t) {
                    $rows[$key] = ['key' => $key, 'name' => $t['name'], 'category' => TemplateCatalog::CATEGORIES[$t['category']],
                        'enabled' => $custom[$key]->enabled ?? true, 'customised' => isset($custom[$key]), 'subject' => $custom[$key]->subject ?? $t['subject']];
                }

                return $rows;
            })
            ->columns([
                TextColumn::make('name')->weight('medium')->description(static fn (array $record): string => Scalar::string($record['subject'])),
                TextColumn::make('category')->badge()->color('gray'),
                IconColumn::make('enabled')->boolean(),
                TextColumn::make('customised')->label('Version')->state(static fn (array $record): string => $record['customised'] ? 'Customised' : 'Default'),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->slideOver()->modalWidth('3xl')
                    ->fillForm(static fn (array $record): array => app(Templates::class)->get(Scalar::string($record['key'])))
                    ->schema(static fn (array $record): array => self::fields(Scalar::string($record['key'])))
                    ->action(static function (array $record, array $data): void {
                        /** @var array{enabled?: bool, subject: string, html_body: string, sender_name?: string|null, sender_email?: string|null} $data */
                        app(Templates::class)->save(Scalar::string($record['key']), $data, auth('staff')->user());
                        Notification::make()->title('Template saved')->success()->send();
                    }),
                Action::make('test')->label('Send test')->icon(Heroicon::OutlinedPaperAirplane)->requiresConfirmation()
                    ->modalDescription(static fn (): string => 'Sends the saved template with sample values to '.auth('staff')->user()?->email.'.')
                    ->action(static function (array $record): void {
                        $id = app(Templates::class)->test(Scalar::string($record['key']), (string) auth('staff')->user()?->email, auth('staff')->user());
                        $id === null
                            ? Notification::make()->title('This template is disabled; nothing was sent.')->warning()->send()
                            : Notification::make()->title('Test email queued')->body('See Email deliveries for its status.')->success()->send();
                    }),
                Action::make('reset')->label('Reset to default')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')->requiresConfirmation()
                    ->visible(static fn (array $record): bool => (bool) $record['customised'])
                    ->action(static function (array $record): void {
                        app(Templates::class)->reset(Scalar::string($record['key']), auth('staff')->user());
                        Notification::make()->title('Back to the built-in default')->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    /** @return list<Component|Field> */
    private static function fields(string $key): array
    {
        $definition = TemplateCatalog::get($key) ?? [];
        $mandatory = in_array($definition['category'] ?? '', TemplateCatalog::MANDATORY, true);
        $variables = implode('  ', array_map(static fn (string $name, string $label): string => "{{ {$name} }} {$label}", array_keys(TemplateCatalog::variables($key)), TemplateCatalog::variables($key)));

        return [
            Toggle::make('enabled')->label('Send this email')->disabled($mandatory)->helperText($mandatory ? 'Account and security emails are always sent.' : null),
            TextInput::make('subject')->required()->maxLength(250)->live(onBlur: true),
            Textarea::make('html_body')->label('HTML body')->required()->rows(14)->live(debounce: 800)->extraInputAttributes(['style' => 'font-family:ui-monospace,monospace;font-size:13px'])
                ->helperText('Allowed: simple HTML (paragraphs, headings, lists, links, bold, images over https). Scripts, styles and forms are removed.'),
            Text::make('Variables: '.$variables),
            TextInput::make('sender_name')->label('Sender name')->maxLength(100)->placeholder('Portal name'),
            TextInput::make('sender_email')->label('Sender email')->email()->maxLength(254)->placeholder(config()->string('mail.from.address', ''))
                ->helperText('Must be on a domain this installation may send for (the mail domain or a verified portal domain).'),
            Text::make(static fn (Get $get): HtmlString => self::preview($key, Scalar::string($get('subject')), Scalar::string($get('html_body')))),
        ];
    }

    /** Live preview with sample values, in a sandboxed frame (no scripts, no same-origin access). */
    private static function preview(string $key, string $subject, string $html): HtmlString
    {
        try {
            $rendered = app(Templates::class)->preview($key, $subject, $html);
        } catch (ValidationException $exception) {
            return new HtmlString('<p style="color:#dc2626">'.e($exception->getMessage()).'</p>');
        }

        return new HtmlString('<p style="font-size:13px;color:#737373;margin-bottom:6px">Preview with sample values · <strong>'.e($rendered['subject']).'</strong></p>'
            .'<iframe sandbox="" title="Email preview" style="width:100%;height:520px;border:1px solid #e5e5e5;border-radius:8px;background:#fff" srcdoc="'
            .htmlspecialchars($rendered['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8').'"></iframe>');
    }
}
