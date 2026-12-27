<?php

namespace App\Domain\Processing\Http\Resources;

use App\Domain\Processing\Models\ProcessingTask;
use Illuminate\Http\Request;

/**
 * @mixin ProcessingTask
 */
final class ProcessingTaskDetailResource extends ProcessingTaskResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'reference_no' => $this->reference_no_encrypted,
            'medical_result' => $this->medical_result_encrypted,
        ];
    }
}
