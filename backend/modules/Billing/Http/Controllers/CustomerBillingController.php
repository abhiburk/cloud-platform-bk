<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Billing\Contracts\BillingDirectory;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\InvoiceSummary;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Customers\Contracts\CustomerRef;

/**
 * The customer's billing as billing reports it (Phase 16): invoices and wallet of the linked billing account. Amounts
 * and currencies are passed through verbatim; the portal never computes money. Needs `billing.view`.
 */
final class CustomerBillingController
{
    /**
     * Get the customer's billing overview.
     *
     * `status`: `ok`, `not_connected` (no billing engine) or `not_set_up` (no billing account linked yet). When billing
     * cannot be reached right now the answer is 503 and the portal says so.
     *
     * @response array{data: array{status: string, wallet: array{currency: string, status: string, cash_balance: string, available: string|null, low_balance_threshold: string|null}|null, invoices: list<array{id: string, number: string|null, status: string, currency: string, issue_date: string|null, due_date: string|null, total: string, amount_due: string}>}}
     */
    public function show(Request $request, string $customer, BillingProvider $provider): JsonResponse
    {
        self::authorize($request, $customer);
        $directory = app(BillingDirectory::class); // one engine may implement both contracts; injected once by the router
        $link = BillingCustomerLink::query()->where('customer_id', $customer)->first();
        $empty = ['wallet' => null, 'invoices' => []];
        if (! $provider->isConfigured()) {
            return new JsonResponse(['data' => ['status' => 'not_connected'] + $empty]);
        }
        if ($link?->billing_account_id === null) {
            return new JsonResponse(['data' => ['status' => 'not_set_up'] + $empty]);
        }

        try {
            $wallet = $directory->wallet($link->billing_account_id);
            $invoices = $directory->invoices($link->billing_account_id);
        } catch (BillingUnavailable) {
            abort(503, 'Billing is temporarily unavailable. Please try again shortly.');
        }

        return new JsonResponse(['data' => [
            'status' => 'ok',
            'wallet' => $wallet === null ? null : ['currency' => $wallet->currency, 'status' => $wallet->status, 'cash_balance' => $wallet->cashBalance,
                'available' => $wallet->available, 'low_balance_threshold' => $wallet->lowBalanceThreshold],
            'invoices' => array_map(static fn (InvoiceSummary $i): array => ['id' => $i->id, 'number' => $i->number, 'status' => $i->status, 'currency' => $i->currency,
                'issue_date' => $i->issueDate, 'due_date' => $i->dueDate, 'total' => $i->total, 'amount_due' => $i->amountDue], $invoices),
        ]]);
    }

    /** Download an invoice PDF (only invoices of this customer's billing account). */
    public function pdf(Request $request, string $customer, string $invoice, BillingDirectory $directory): Response
    {
        self::authorize($request, $customer);
        $account = BillingCustomerLink::query()->where('customer_id', $customer)->value('billing_account_id');
        try {
            $found = $directory->invoice($invoice);
            abort_if($found === null || $account === null || $found->billingAccountId !== $account || $found->status === 'draft', 404);
            $pdf = $directory->invoicePdf($invoice);
        } catch (BillingUnavailable) {
            abort(503, 'Billing is temporarily unavailable. Please try again shortly.');
        } catch (BillingRefused) {
            abort(404);
        }
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', $found->number ?? $found->id);

        return new Response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"invoice-{$name}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    private static function authorize(Request $request, string $customer): void
    {
        $user = $request->user();
        $ref = new CustomerRef($customer);
        abort_unless($user !== null && $user->can('customer.view', $ref), 404);
        abort_unless($user->can('billing.view', $ref), 403);
    }
}
