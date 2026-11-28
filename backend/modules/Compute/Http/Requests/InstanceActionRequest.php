<?php

declare(strict_types=1);

namespace Modules\Compute\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Compute\Domain\ComputeAction;

final class InstanceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // per machine and action in the controller (404 before 403)
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ComputeAction::class)],
            'force' => ['sometimes', 'boolean'],
            'offering_id' => ['required_if:action,resize', 'nullable', 'uuid'],
        ];
    }
}
