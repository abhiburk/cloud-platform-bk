<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Operations\Contracts\OperationSummary;

/** @property OperationSummary $resource */
final class OperationSummaryResource extends JsonResource
{
    /** @return array{id: string, object: 'operation', type: string, state: string, resource_id: string|null, error_message: string|null, created_at: string|null, finished_at: string|null} */
    public function toArray(Request $request): array
    {
        $op = $this->resource;

        return [
            'id' => $op->id,
            'object' => 'operation',
            'type' => $op->type,
            'state' => $op->state->value,
            'resource_id' => $op->resourceId,
            'error_message' => $op->errorMessage,
            'created_at' => $op->createdAt,
            'finished_at' => $op->finishedAt,
        ];
    }
}
