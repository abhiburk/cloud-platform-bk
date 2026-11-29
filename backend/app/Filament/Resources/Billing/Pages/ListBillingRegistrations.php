<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\BillingRegistrationResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Application\BillingSync;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Shared\Domain\Scalar;

/** Billing connection and synchronisation controls (Phase 14). Secrets are write-only. */
final class ListBillingRegistrations extends ListRecords
{
    protected static string $resource = BillingRegistrationResource::class;

    public function getSubheading(): string
    {
        $settings = BillingSettings::query()->first();
        if ($settings === null || blank($settings->cloudbill_url)) {
            return 'CloudBill is not connected. Registrations and usage wait until it is.';
        }
        $checked = $settings->health_checked_at?->diffForHumans() ?? 'never';

        return "CloudBill at {$settings->cloudbill_url}: ".($settings->health_status ?? 'not checked')." (checked {$checked}). {$settings->health_message}";
    }

    protected function getHeaderActions(): array
    {
        $guard = static fn (): bool => auth('staff')->user()?->can('billing.manage') === true;
        $run = static function (callable $work, string $done): void {
            try {
                $result = $work();
                Notification::make()->title($done)->body(is_string($result) ? $result : null)->success()->send();
            } catch (BillingUnavailable|BillingRefused $exception) {
                Notification::make()->title('CloudBill did not accept this')->body($exception->getMessage())->danger()->persistent()->send();
            }
        };

        return [
            Action::make('connection')->label('CloudBill connection')->icon('heroicon-o-link')->visible($guard)
                ->modalDescription('The same settings serve a remote CloudBill or one bundled on your servers: only the address differs. Leave the key or secret empty to keep the stored one.')
                ->fillForm(static fn (): array => ['cloudbill_url' => BillingSettings::query()->first()?->cloudbill_url])
                ->schema([
                    TextInput::make('cloudbill_url')->label('CloudBill address')->url()->required()->placeholder('https://billing.example.com'),
                    TextInput::make('cloudbill_api_key')->label('Integration API key')->password()->placeholder('cbk_… (stored encrypted)'),
                    TextInput::make('webhook_secret')->label('Webhook signing secret')->password()->placeholder('whsec_… (only if created in CloudBill)'),
                ])
                ->action(static function (array $data): void {
                    $health = app(BillingIntegration::class)->connect(Scalar::string($data['cloudbill_url'] ?? null), Scalar::nullableString($data['cloudbill_api_key'] ?? null),
                        Scalar::nullableString($data['webhook_secret'] ?? null), auth('staff')->user());
                    Notification::make()->title("CloudBill: {$health->status}")->body($health->message)
                        ->color(in_array($health->status, ['ok', 'degraded'], true) ? 'success' : 'danger')->persistent()->send();
                }),
            ActionGroup::make([
                Action::make('health')->label('Check health')->icon('heroicon-o-heart')
                    ->action(static fn () => $run(static fn (): string => app(BillingIntegration::class)->checkHealth()->message, 'Health checked')),
                Action::make('webhooks')->label('Register webhooks')->icon('heroicon-o-bell')->requiresConfirmation()
                    ->modalDescription('Asks CloudBill to send resource and enforcement events to this portal\'s address. CloudBill accepts only public HTTPS addresses.')
                    ->action(static fn () => $run(static fn (): string => 'Events will arrive at '.app(BillingIntegration::class)->subscribeWebhooks(auth('staff')->user()), 'Webhooks registered')),
                Action::make('meters')->label('Meter codes')->icon('heroicon-o-scale')
                    ->modalDescription('The CloudBill meter that prices each kind of usage. Usage without a code stays here and is not billed.')
                    ->fillForm(static fn (): array => ['meter_codes' => BillingSettings::query()->first()->meter_codes ?? []])
                    ->schema(array_map(static fn (UsageMeter $m): TextInput => TextInput::make("meter_codes.{$m->value}")->label("{$m->value} ({$m->unit()})")->maxLength(100), UsageMeter::cases()))
                    ->action(static function (array $data): void {
                        /** @var array<string, string|null> $codes */
                        $codes = Scalar::map($data['meter_codes'] ?? null);
                        app(BillingIntegration::class)->saveMeterCodes($codes, auth('staff')->user());
                        Notification::make()->title('Meter codes saved')->success()->send();
                    }),
                Action::make('sync')->label('Sync now')->icon('heroicon-o-arrow-path')
                    ->action(static fn () => $run(static function (): string {
                        $sync = app(BillingSync::class);

                        return "Resource changes sent: {$sync->syncResources()}. Usage records delivered: {$sync->deliverUsage()}.";
                    }, 'Synchronised')),
                Action::make('reconcile')->label('Reconcile now')->icon('heroicon-o-scale')
                    ->action(static fn () => $run(static fn (): string => 'Reconciliation '.app(BillingSync::class)->reconcile()->status.'.', 'Reconciled')),
            ])->label('Integration')->button()->color('gray')->visible($guard),
        ];
    }
}
