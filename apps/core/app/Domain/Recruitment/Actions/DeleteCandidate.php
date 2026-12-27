<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Candidate;

final class DeleteCandidate
{
    public function execute(Candidate $candidate): void
    {
        $candidate->delete();
    }
}
