<?php

declare(strict_types=1);

namespace Modules\Usage\Application;

use Illuminate\Support\Facades\Date;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Domain\Models\UsageAlert;
use Modules\Usage\Domain\Models\UsageRecord;

/**
 * Usage alerts (Phase 17): when a customer's technical usage of a meter this month reaches its threshold, its users
 * are told once that month (portal and, if they want, email). Quantities only, never money.
 */
final readonly class UsageAlerts
{
    public function __construct(private CustomerNotifier $notifier) {}

    /** @return int alerts sent */
    public function evaluate(): int
    {
        $period = Date::now()->utc()->format('Y-m');
        $start = Date::now()->utc()->startOfMonth();
        $sent = 0;
        foreach (UsageAlert::query()->where(static fn ($q) => $q->whereNull('last_alerted_period')->orWhere('last_alerted_period', '!=', $period))->get() as $alert) {
            $total = Scalar::decimal(UsageRecord::query()->where('customer_id', $alert->customer_id)->where('meter', $alert->meter)
                ->where('status', 'current')->where('period_start', '>=', $start)->sum('quantity'));
            if (bccomp($total, Scalar::decimal($alert->threshold), 9) < 0) {
                continue;
            }
            // Claim the month first, so parallel runs alert once.
            if (UsageAlert::query()->whereKey($alert->id)->where(static fn ($q) => $q->whereNull('last_alerted_period')->orWhere('last_alerted_period', '!=', $period))
                ->update(['last_alerted_period' => $period]) !== 1) {
                continue;
            }
            $unit = UsageMeter::tryFrom($alert->meter)?->unit() ?? '';
            $label = str_replace(['.', '_'], ' ', $alert->meter);
            [$shownTotal, $shownThreshold] = [self::clean($total), self::clean($alert->threshold)];
            $this->notifier->notify($alert->customer_id, 'usage.alert', "Usage alert: {$label}", "{$shownTotal} {$unit} used this month (alert at {$shownThreshold}).", '/', 'customer.view',
                'usage.alert', ['meter' => $label, 'total' => $shownTotal, 'threshold' => $shownThreshold, 'unit' => $unit, 'period' => Date::now()->utc()->format('F Y')]);
            app(CustomerEvents::class)->publish($alert->customer_id, 'usage.alert', ['meter' => $alert->meter, 'unit' => $unit, 'total' => $shownTotal, 'threshold' => $shownThreshold, 'period' => $period]);
            $sent++;
        }

        return $sent;
    }

    private static function clean(string $decimal): string
    {
        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }
}
