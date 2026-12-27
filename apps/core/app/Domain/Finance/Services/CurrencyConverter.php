<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\ExchangeRate;
use Illuminate\Validation\ValidationException;

/**
 * Exact multi-currency resolver and converter using stored exchange rates and bcmath.
 * Never uses floating-point arithmetic.
 */
final class CurrencyConverter
{
    /**
     * Resolves an exchange rate converting 1 unit of $fromCurrency into $toCurrency
     * on or before $asOfDate. Supports explicit rate ID or automatic inverse fallback.
     *
     * @return array{exchange_rate_id: string, rate: numeric-string, inverted: bool}
     *
     * @throws ValidationException
     */
    public function resolveRate(
        string $tenantId,
        string $fromCurrency,
        string $toCurrency,
        string $asOfDate,
        ?string $exchangeRateId = null,
    ): array {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));

        if ($exchangeRateId !== null && trim($exchangeRateId) !== '') {
            /** @var ExchangeRate|null $explicit */
            $explicit = ExchangeRate::query()
                ->where('tenant_id', $tenantId)
                ->where('id', trim($exchangeRateId))
                ->first();

            if ($explicit === null) {
                throw ValidationException::withMessages([
                    'exchange_rate_id' => ['Stored exchange rate was not found for this agency.'],
                ]);
            }

            if ($explicit->base_currency === $from && $explicit->quote_currency === $to) {
                /** @var numeric-string $rate */
                $rate = is_numeric($explicit->rate) ? $explicit->rate : '0';

                return [
                    'exchange_rate_id' => $explicit->id,
                    'rate' => bcadd($rate, '0', 8),
                    'inverted' => false,
                ];
            }

            if ($explicit->base_currency === $to && $explicit->quote_currency === $from) {
                /** @var numeric-string $rawRate */
                $rawRate = is_numeric($explicit->rate) ? $explicit->rate : '0';
                if (bccomp($rawRate, '0', 8) <= 0) {
                    throw ValidationException::withMessages([
                        'exchange_rate_id' => ['Exchange rate must be greater than zero.'],
                    ]);
                }

                return [
                    'exchange_rate_id' => $explicit->id,
                    'rate' => bcdiv('1', $rawRate, 8),
                    'inverted' => true,
                ];
            }

            throw ValidationException::withMessages([
                'exchange_rate_id' => ["Exchange rate {$explicit->base_currency}/{$explicit->quote_currency} does not match {$from}/{$to}."],
            ]);
        }

        /** @var ExchangeRate|null $direct */
        $direct = ExchangeRate::query()
            ->where('tenant_id', $tenantId)
            ->where('base_currency', $from)
            ->where('quote_currency', $to)
            ->whereDate('effective_date', '<=', $asOfDate)
            ->orderByDesc('effective_date')
            ->first();

        if ($direct !== null) {
            /** @var numeric-string $rate */
            $rate = is_numeric($direct->rate) ? $direct->rate : '0';

            return [
                'exchange_rate_id' => $direct->id,
                'rate' => bcadd($rate, '0', 8),
                'inverted' => false,
            ];
        }

        /** @var ExchangeRate|null $inverse */
        $inverse = ExchangeRate::query()
            ->where('tenant_id', $tenantId)
            ->where('base_currency', $to)
            ->where('quote_currency', $from)
            ->whereDate('effective_date', '<=', $asOfDate)
            ->orderByDesc('effective_date')
            ->first();

        if ($inverse !== null) {
            /** @var numeric-string $rawRate */
            $rawRate = is_numeric($inverse->rate) ? $inverse->rate : '0';
            if (bccomp($rawRate, '0', 8) > 0) {
                return [
                    'exchange_rate_id' => $inverse->id,
                    'rate' => bcdiv('1', $rawRate, 8),
                    'inverted' => true,
                ];
            }
        }

        throw ValidationException::withMessages([
            'exchange_rate' => ["No stored exchange rate found for {$from} -> {$to} on or before {$asOfDate}."],
        ]);
    }

    /**
     * Converts a positive decimal amount using a scale-8 exchange rate, rounding half-up to scale 4.
     *
     * @param  numeric-string  $amount
     * @param  numeric-string  $rate
     * @return numeric-string
     */
    public function convert(string $amount, string $rate): string
    {
        $product = bcmul($amount, $rate, 6);

        return bcadd($product, '0.00005', 4);
    }

    /**
     * Normalizes a decimal string input to exact scale 4 without float coercion.
     *
     * @return numeric-string
     *
     * @throws ValidationException
     */
    public function normalizeMoney(mixed $raw, string $field = 'amount'): string
    {
        $str = is_int($raw) ? (string) $raw : (is_string($raw) ? trim($raw) : '');

        if (preg_match('/^\d+(\.\d{1,4})?$/', $str) !== 1) {
            throw ValidationException::withMessages([
                $field => ['Amount must be a non-negative decimal string with up to 4 decimal places.'],
            ]);
        }

        /** @var numeric-string $str */
        return bcadd($str, '0', 4);
    }
}
