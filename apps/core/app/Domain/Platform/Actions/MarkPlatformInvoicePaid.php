<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\Subscription;
use Illuminate\Validation\ValidationException;

final class MarkPlatformInvoicePaid
{
    /**
     * @param  array{
     *     payment_method: string,
     *     payment_reference?: string|null,
     *     notes?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(PlatformInvoice $invoice, array $data): PlatformInvoice
    {
        if (! in_array($invoice->status, [PlatformInvoice::STATUS_ISSUED, PlatformInvoice::STATUS_PAST_DUE], true)) {
            throw ValidationException::withMessages([
                'invoice' => ["Only issued or past-due invoices can be marked paid (current status: {$invoice->status})."],
            ]);
        }

        $invoice->update([
            'status' => PlatformInvoice::STATUS_PAID,
            'paid_amount' => $invoice->total_amount,
            'paid_at' => now(),
            'payment_method' => trim($data['payment_method']),
            'payment_reference' => isset($data['payment_reference']) && trim($data['payment_reference']) !== ''
                ? trim($data['payment_reference'])
                : null,
            'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : $invoice->notes,
        ]);

        $subscription = Subscription::query()->find($invoice->subscription_id);
        if ($subscription !== null && $subscription->status === Subscription::STATUS_PAST_DUE) {
            $subscription->update(['status' => Subscription::STATUS_ACTIVE]);
        }

        return $invoice->load(['tenant', 'subscription.plan', 'lines']);
    }
}
