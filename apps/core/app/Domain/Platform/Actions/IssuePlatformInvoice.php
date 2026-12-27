<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformInvoice;
use Illuminate\Validation\ValidationException;

final class IssuePlatformInvoice
{
    /**
     * @throws ValidationException
     */
    public function execute(PlatformInvoice $invoice): PlatformInvoice
    {
        if ($invoice->status !== PlatformInvoice::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'invoice' => ["Only draft invoices can be issued (current status: {$invoice->status})."],
            ]);
        }

        $invoice->update([
            'status' => PlatformInvoice::STATUS_ISSUED,
            'issued_at' => now(),
        ]);

        return $invoice->load(['tenant', 'subscription.plan', 'lines']);
    }
}
