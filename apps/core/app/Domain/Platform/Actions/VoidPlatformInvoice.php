<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformInvoice;
use Illuminate\Validation\ValidationException;

final class VoidPlatformInvoice
{
    /**
     * @throws ValidationException
     */
    public function execute(PlatformInvoice $invoice): PlatformInvoice
    {
        if ($invoice->status === PlatformInvoice::STATUS_PAID) {
            throw ValidationException::withMessages([
                'invoice' => ['Paid platform invoices cannot be voided.'],
            ]);
        }

        if ($invoice->status === PlatformInvoice::STATUS_VOID) {
            throw ValidationException::withMessages([
                'invoice' => ['This invoice is already void.'],
            ]);
        }

        $invoice->update(['status' => PlatformInvoice::STATUS_VOID]);

        return $invoice->load(['tenant', 'subscription.plan', 'lines']);
    }
}
