<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Profile fields a customer may change itself (reference, status and reseller stay with the provider). */
final class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checked in the controller after resolving the customer (404 before 403)
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(['company', 'individual'])],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
        ];
    }
}
