<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\HtmlString;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Domain\Models\Membership;
use Modules\Onboarding\Application\Journey;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Provider Admin view of a customer's self-service onboarding (Phase 14A v2, ADR-0039). */
final class OnboardingActions
{
    private const LABELS = ['verify_email' => 'Confirm email', 'account_type' => 'Account type', 'profile' => 'Profile', 'billing' => 'Billing details', 'payment' => 'Payment'];

    /** Where the customer's owner is in the journey, so support can see what is missing. */
    public static function progress(): Action
    {
        return Action::make('onboarding_progress')->label('Onboarding progress')->icon('heroicon-o-list-bullet')->color('gray')
            ->visible(static fn (Customer $record): bool => $record->status === Customer::STATUS_PENDING)
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalContent(static function (Customer $record): HtmlString {
                $owner = Membership::query()->where('customer_id', $record->id)->orderBy('created_at')->value('portal_user_id');
                if (! is_string($owner)) {
                    return new HtmlString('<p>No portal user belongs to this customer yet.</p>');
                }
                $rows = [];
                foreach (is_array($steps = app(Journey::class)->progress($owner, false)['steps'] ?? null) ? $steps : [] as $step) {
                    $s = Scalar::map($step);
                    $key = Scalar::string($s['key'] ?? null);
                    $reason = Scalar::nullableString($s['reason'] ?? null);
                    $rows[] = '<li><strong>'.e(self::LABELS[$key] ?? $key).'</strong>: '.e(str_replace('_', ' ', Scalar::string($s['status'] ?? null))).($reason !== null ? ' — '.e($reason) : '').'</li>';
                }

                return new HtmlString('<ul class="list-disc ps-5 space-y-1">'.implode('', $rows).'</ul>');
            });
    }

    /** Staff finished the setup with the customer (e.g. billing arranged directly): open the platform to them. */
    public static function complete(): Action
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('customers.manage') === true;

        return Action::make('complete_onboarding')->label('Complete onboarding')->icon('heroicon-o-check-circle')->color('success')
            ->visible(static fn (Customer $record): bool => $manage() && $record->status === Customer::STATUS_PENDING)->authorize($manage)
            ->requiresConfirmation()->modalDescription('The customer gets full access to the portal now. Make sure billing is arranged: the platform does not check it when you do this.')
            ->schema([Textarea::make('reason')->label('Why')->required()->maxLength(500)])
            ->action(static function (Customer $record, array $data): void {
                $actor = auth('staff')->user();
                app(CustomerOnboarding::class)->markOnboarded($record->id, $actor);
                app(Audit::class)->record('customer.onboarding_completed_by_staff', $record, ['reason' => $data['reason'] ?? null], $actor);
            });
    }
}
