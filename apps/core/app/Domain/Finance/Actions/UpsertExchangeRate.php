<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\ExchangeRate;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class UpsertExchangeRate
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     base_currency: string,
     *     quote_currency: string,
     *     rate: string,
     *     effective_date: string,
     *     source?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): ExchangeRate
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('UpsertExchangeRate requires an active tenant context.');
        }

        $base = strtoupper(trim($data['base_currency']));
        $quote = strtoupper(trim($data['quote_currency']));

        if ($base === $quote) {
            throw ValidationException::withMessages([
                'quote_currency' => ['Base currency and quote currency must be different.'],
            ]);
        }

        $rateStr = trim($data['rate']);
        if (preg_match('/^\d+(\.\d{1,8})?$/', $rateStr) !== 1) {
            throw ValidationException::withMessages([
                'rate' => ['Exchange rate must be a positive decimal with up to 8 decimal places.'],
            ]);
        }

        /** @var numeric-string $rateStr */
        $rate = bcadd($rateStr, '0', 8);

        if (bccomp($rate, '0.00000000', 8) <= 0) {
            throw ValidationException::withMessages([
                'rate' => ['Exchange rate must be greater than zero.'],
            ]);
        }

        /** @var ExchangeRate $record */
        $record = ExchangeRate::query()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'base_currency' => $base,
                'quote_currency' => $quote,
                'effective_date' => $data['effective_date'],
            ],
            [
                'rate' => $rate,
                'source' => isset($data['source']) && trim($data['source']) !== '' ? trim($data['source']) : null,
                'created_by' => $actor?->id,
            ]
        );

        $this->auditLogger->record(
            'exchange_rate_saved',
            $record,
            null,
            [
                'base_currency' => $base,
                'quote_currency' => $quote,
                'rate' => $rate,
                'effective_date' => $data['effective_date'],
            ],
            $actor
        );

        return $record;
    }
}
