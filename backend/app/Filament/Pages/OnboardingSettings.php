<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Modules\Onboarding\Application\OnboardingRules;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Self-service sign-up and onboarding rules (Phase 14A v2, ADR-0039). Billing rules (tax ID formats, minimum top-up,
 * postpaid approval) are set in billing; these only narrow what the portal offers.
 *
 * @property-read Schema $form
 */
final class OnboardingSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Sign-up and onboarding';

    protected static ?string $title = 'Sign-up and onboarding';

    protected static ?string $slug = 'onboarding-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('customers.manage') === true;
    }

    public function mount(): void
    {
        $this->form->fill(app(OnboardingRules::class)->current());
    }

    public function getSubheading(): string
    {
        return 'Who can create an account on the customer portal, and what the onboarding steps ask for. Customers can use the platform only after billing reports their account ready.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Sign-up')->columns(2)->schema([
                Radio::make('registration')->label('Who can create an account')->required()->options([
                    'open' => 'Anyone (self-service sign-up)',
                    'invitation' => 'Invited people only',
                    'closed' => 'Nobody (accounts are created by staff)',
                ]),
                TextInput::make('terms_version')->label('Terms version')->maxLength(50)
                    ->helperText('Recorded with each sign-up, e.g. 2026-11. The terms link itself is set under Portal branding → Legal.'),
                Toggle::make('phone_required')->label('Require a phone number'),
                Toggle::make('tickets_during_onboarding')->label('Allow support tickets during onboarding'),
            ]),
            Section::make('Billing choices')->description('Leave a list empty to offer everything billing supports.')->columns(2)->schema([
                CheckboxList::make('payment_models')->label('Payment options')->required()->options(['prepaid' => 'Prepaid (add funds first)', 'postpaid' => 'Postpaid (monthly invoice)']),
                TagsInput::make('allowed_countries')->label('Countries')->placeholder('IN, US…')->helperText('ISO codes, e.g. IN.'),
                TagsInput::make('allowed_currencies')->label('Currencies')->placeholder('INR, USD…')->helperText('ISO codes, e.g. INR. Only currencies billing sells in are offered.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')->footer([
                Actions::make([
                    Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s']),
                    Action::make('open')->label('Open sign-up page')->color('gray')->url(static fn (): string => app(PortalUrls::class)->to('/signup'))->openUrlInNewTab(),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        try {
            app(OnboardingRules::class)->save(Scalar::map($this->form->getState()), auth('staff')->user());
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Please check the settings')->body(implode("\n", $exception->validator->errors()->all()))->send();

            return;
        }
        Notification::make()->success()->title('Onboarding settings saved')->send();
    }
}
