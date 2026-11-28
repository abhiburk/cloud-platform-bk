<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Customers\Application\AccessibleCustomers;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\CustomerContact;
use Modules\Customers\Http\Requests\ContactRequest;
use Modules\Customers\Http\Resources\ContactResource;

/** A customer's operational contacts. Viewing needs customer.view, changing needs customer.update. */
final class ContactController
{
    /**
     * List contacts.
     */
    public function index(Request $request, string $customer, AccessibleCustomers $accessible): AnonymousResourceCollection
    {
        $model = CustomerController::find($request, $customer, $accessible);

        return ContactResource::collection($model->contacts()->orderByDesc('is_primary')->orderBy('name')->get());
    }

    /**
     * Add a contact.
     */
    public function store(ContactRequest $request, string $customer, AccessibleCustomers $accessible, Customers $customers): ContactResource
    {
        $model = $this->editable($request, $customer, $accessible);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return new ContactResource($customers->addContact($model, $data));
    }

    /**
     * Update a contact.
     */
    public function update(ContactRequest $request, string $customer, string $contact, AccessibleCustomers $accessible, Customers $customers): ContactResource
    {
        $record = $this->contact($this->editable($request, $customer, $accessible), $contact);

        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $customers->updateContact($record, $data);

        return new ContactResource($record->refresh());
    }

    /**
     * Remove a contact.
     */
    public function destroy(Request $request, string $customer, string $contact, AccessibleCustomers $accessible, Customers $customers): Response
    {
        $customers->removeContact($this->contact($this->editable($request, $customer, $accessible), $contact));

        return response()->noContent();
    }

    private function editable(Request $request, string $customer, AccessibleCustomers $accessible): Customer
    {
        $model = CustomerController::find($request, $customer, $accessible);
        abort_unless($request->user()?->can('update', $model) === true, 403);

        return $model;
    }

    private function contact(Customer $customer, string $contactId): CustomerContact
    {
        return $customer->contacts()->whereKey($contactId)->first() ?? abort(404);
    }
}
