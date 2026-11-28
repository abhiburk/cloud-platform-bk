<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Customers\Domain\Models\CustomerContact;

final class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checked in the controller after resolving the customer
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:50'],
            'role' => ['required', Rule::in(CustomerContact::ROLES)],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
