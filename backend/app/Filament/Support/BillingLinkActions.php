<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Contracts\BillingDirectory;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Customers\Domain\Models\Customer;
use Modules\Shared\Domain\Scalar;

/** The customer's explicit link to a billing customer (Phase 14): never inferred from names, emails or ids. */
final class BillingLinkActions
{
    public static function group(): ActionGroup
    {
        $link = static fn (Customer $c): ?BillingCustomerLink => BillingCustomerLink::query()->where('customer_id', $c->id)->first();
        $guard = static fn (): bool => auth('staff')->user()?->can('billing.manage') === true;
        $safely = static function (callable $work, string $done): void {
            try {
                $work();
                Notification::make()->title($done)->success()->send();
            } catch (BillingUnavailable|BillingRefused $exception) {
                Notification::make()->title('CloudBill did not accept this')->body($exception->getMessage())->danger()->persistent()->send();
            }
        };

        return ActionGroup::make([
            Action::make('billing_status')->label(static fn (Customer $c): string => ($l = $link($c)) === null ? 'Not linked to billing' : 'Billing customer '.$l->cloudbill_customer_id)
                ->disabled()->icon('heroicon-o-information-circle'),
            Action::make('billing_link')->label('Link existing billing customer')->icon('heroicon-o-link')
                ->modalDescription('Enter the customer id from CloudBill. It is checked there before linking; one CloudBill customer belongs to one customer here.')
                ->schema([TextInput::make('cloudbill_customer_id')->label('CloudBill customer id')->required()->maxLength(64)])
                ->action(static fn (Customer $c, array $data) => $safely(static fn () => app(BillingIntegration::class)
                    ->linkCustomer($c->id, Scalar::string($data['cloudbill_customer_id'] ?? null), null, auth('staff')->user()), 'Linked')),
            Action::make('billing_create')->label('Create in CloudBill')->icon('heroicon-o-plus')
                ->visible(static fn (Customer $c): bool => $link($c) === null)
                ->requiresConfirmation()
                ->modalDescription(static fn (Customer $c): string => $c->country_code === null
                    ? 'Set the customer\'s country first: CloudBill needs it for tax.'
                    : "Creates the billing customer {$c->name} ({$c->country_code}) with this customer's id as its external reference.")
                ->action(static function (Customer $c) use ($safely): void {
                    if ($c->country_code === null) {
                        Notification::make()->title('Set the customer\'s country first')->danger()->send();

                        return;
                    }
                    $safely(static fn () => app(BillingIntegration::class)->createCustomer(new CustomerProfile(
                        $c->id, $c->type, $c->legal_name ?? $c->name, $c->name, $c->email, $c->phone, $c->country_code,
                    ), auth('staff')->user()), 'Created in CloudBill and linked');
                }),
            Action::make('billing_account')->label('Billing account for credit checks')->icon('heroicon-o-banknotes')
                ->visible(static fn (Customer $c): bool => $link($c) !== null)
                ->fillForm(static fn (Customer $c): array => ['billing_account_id' => $link($c)?->billing_account_id])
                ->schema([Select::make('billing_account_id')->label('Billing account')->placeholder('None')
                    ->options(static function (Customer $c) use ($link): array {
                        try {
                            $options = [];
                            foreach (app(BillingDirectory::class)->billingAccounts((string) $link($c)?->cloudbill_customer_id) as $account) {
                                $options[$account->id] = "{$account->name} ({$account->currency}, {$account->status})";
                            }

                            return $options;
                        } catch (BillingUnavailable) {
                            return [];
                        }
                    })])
                ->action(static fn (Customer $c, array $data) => $safely(static fn () => app(BillingIntegration::class)
                    ->setBillingAccount($c->id, Scalar::nullableString($data['billing_account_id'] ?? null), auth('staff')->user()), 'Saved')),
            Action::make('billing_unlink')->label('Remove billing link')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(static fn (Customer $c): bool => $link($c) !== null)->requiresConfirmation()
                ->action(static fn (Customer $c) => $safely(static fn () => app(BillingIntegration::class)->unlinkCustomer($c->id, auth('staff')->user()), 'Link removed')),
        ])->label('Billing')->icon('heroicon-o-banknotes')->button()->color('gray')->visible($guard);
    }
}
