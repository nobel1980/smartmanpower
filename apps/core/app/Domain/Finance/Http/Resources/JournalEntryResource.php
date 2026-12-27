<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalEntry
 */
final class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalsByCurrency = [];
        if ($this->relationLoaded('lines')) {
            $map = [];
            foreach ($this->lines as $line) {
                $ccy = $line->currency;
                /** @var numeric-string $lineDebit */
                $lineDebit = is_numeric($line->debit) ? $line->debit : '0';
                $map[$ccy] = bcadd($map[$ccy] ?? '0.0000', $lineDebit, 4);
            }
            ksort($map);
            foreach ($map as $ccy => $total) {
                $totalsByCurrency[] = [
                    'currency' => $ccy,
                    'total' => $total,
                ];
            }
        }

        $reversedById = null;
        if ($this->relationLoaded('reversedByEntry')) {
            $reversedById = $this->reversedByEntry?->id;
        }

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'entry_no' => $this->entry_no,
            'entry_date' => $this->entry_date->toDateString(),
            'description' => $this->description,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'reverses_entry_id' => $this->reverses_entry_id,
            'reversed_by_entry_id' => $reversedById,
            'is_reversed' => $reversedById !== null,
            'is_reversal' => $this->reverses_entry_id !== null,
            'idempotency_key' => $this->idempotency_key,
            'posted_by' => $this->whenLoaded('postedBy', fn () => $this->postedBy !== null ? [
                'id' => $this->postedBy->id,
                'name' => $this->postedBy->name,
            ] : null),
            'posted_at' => $this->posted_at->toISOString(),
            'totals_by_currency' => $totalsByCurrency,
            'lines' => JournalLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
