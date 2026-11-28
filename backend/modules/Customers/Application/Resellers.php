<?php

declare(strict_types=1);

namespace Modules\Customers\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Reseller records (Phase 6, one level). Suspending a reseller ends its users' access to its customers; the
 * customers themselves keep working. No financial attributes (commissions, margins) by design.
 */
final readonly class Resellers
{
    public function __construct(private Audit $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Reseller
    {
        $valid = $this->validate($data);

        return DB::transaction(function () use ($valid): Reseller {
            $reseller = Reseller::query()->create($valid);
            $this->audit->record('reseller.created', $reseller, $valid);

            return $reseller;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Reseller $reseller, array $data): void
    {
        $valid = $this->validate($data, $reseller);

        DB::transaction(function () use ($reseller, $valid): void {
            $reseller->fill($valid);
            $changes = $reseller->getDirty();
            $reseller->save();
            if ($changes !== []) {
                $this->audit->record('reseller.updated', $reseller, $changes);
            }
        });
    }

    public function setStatus(Reseller $reseller, string $status, ?string $reason = null): void
    {
        if (! in_array($status, [Reseller::STATUS_ACTIVE, Reseller::STATUS_SUSPENDED], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($status === $reseller->status) {
            return;
        }

        DB::transaction(function () use ($reseller, $status, $reason): void {
            $from = $reseller->status;
            $reseller->forceFill(['status' => $status])->save();
            $this->audit->record('reseller.status_changed', $reseller, ['from' => $from, 'to' => $status, 'reason' => $reason]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, ?Reseller $reseller = null): array
    {
        return Scalar::map(Validator::make($data, [
            'name' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($reseller): void {
                if (is_string($value) && Reseller::query()->whereRaw('lower(name) = lower(?)', [trim($value)])
                    ->when($reseller !== null, static fn ($q) => $q->whereKeyNot($reseller?->id))->exists()) {
                    $fail('Another reseller already has this name.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ])->validate());
    }
}
