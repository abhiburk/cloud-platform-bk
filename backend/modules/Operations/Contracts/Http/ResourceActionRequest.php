<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Http;

use Illuminate\Foundation\Http\FormRequest;

/** An action and its inputs; each action validates its own inputs (ownership, sizes, ports…). */
final class ResourceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // per resource and action (404 before 403)
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'max:50'],
            'force' => ['sometimes', 'boolean'],
            'offering_id' => ['sometimes', 'nullable', 'uuid'],
            'instance_id' => ['sometimes', 'nullable', 'uuid'],
            'network_id' => ['sometimes', 'nullable', 'uuid'],
            'size_gb' => ['sometimes', 'integer', 'min:1', 'max:65536'],
            'protocol' => ['sometimes', 'string', 'in:tcp,udp,icmp'],
            'start_port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'end_port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535', 'gte:start_port'],
            'source_cidrs' => ['sometimes', 'array', 'min:1', 'max:20'],
            'source_cidrs.*' => ['string', 'max:43'],
        ];
    }

    /** @return array<string, mixed> */
    public function actionInput(): array
    {
        $input = $this->validated();
        unset($input['action']);

        return $input;
    }
}
