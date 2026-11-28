<?php

declare(strict_types=1);

namespace Modules\Operations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Operations\Domain\Models\Operation;
use Modules\Operations\Domain\Models\OperationEvent;

/** @mixin Operation */
final class OperationResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'operation', type: string, state: string, resource_id: string|null,
     *     error_code: string|null, error_message: string|null, created_at: string, finished_at: string|null,
     *     history: list<array{state: string, message: string|null, at: string}>
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'operation',
            'type' => $this->type,
            'state' => $this->state->value,
            'resource_id' => $this->resource_id,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'finished_at' => $this->finished_at?->toIso8601ZuluString(),
            'history' => array_values($this->events()->orderBy('created_at')->orderBy('id')->get()->map(static fn (OperationEvent $event): array => [
                'state' => $event->state->value, 'message' => $event->message, 'at' => $event->created_at->toIso8601ZuluString(),
            ])->all()),
        ];
    }
}
