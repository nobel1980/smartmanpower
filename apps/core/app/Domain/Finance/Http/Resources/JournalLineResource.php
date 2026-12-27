<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\JournalLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalLine
 */
final class JournalLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => $this->line_no,
            'account_id' => $this->account_id,
            'account' => $this->whenLoaded('account', fn () => $this->account !== null ? [
                'id' => $this->account->id,
                'code' => $this->account->code,
                'name' => $this->account->name,
                'type' => $this->account->type,
            ] : null),
            'currency' => $this->currency,
            'debit' => $this->debit,
            'credit' => $this->credit,
            'memo' => $this->memo,
        ];
    }
}
