<?php

declare(strict_types=1);

namespace Modules\Orchestration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The order's shape; what the parameters must be depends on the offering's category (checked by its provisioner). */
final class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // per customer in the service
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'uuid'],
            'offering_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:1', 'max:63', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._-]*$/'],
            'parameters' => ['sometimes', 'array'],
            'parameters.image_id' => ['sometimes', 'uuid'],
            'parameters.network_id' => ['sometimes', 'uuid'],
            'parameters.vpc_id' => ['sometimes', 'uuid'],
            'parameters.target_id' => ['sometimes', 'uuid'],
            'parameters.size_gb' => ['sometimes', 'integer', 'min:1', 'max:65536'],
            'parameters.cidr' => ['sometimes', 'string', 'max:18'],
            'parameters.gateway' => ['sometimes', 'ip'],
            'parameters.netmask' => ['sometimes', 'ip'],
            'subscription_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, mixed> only the known parameters */
    public function parameters(): array
    {
        $parameters = $this->validated()['parameters'] ?? null;
        $clean = [];
        foreach (is_array($parameters) ? $parameters : [] as $key => $value) {
            if (is_string($key)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
