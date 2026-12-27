<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\CandidateDocument;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Support\Facades\DB;

final class DeleteCandidateDocument
{
    public function __construct(private readonly DocumentStorage $storage) {}

    public function execute(CandidateDocument $document): void
    {
        $document->loadMissing('file');
        $file = $document->file;

        DB::transaction(function () use ($document, $file): void {
            $document->delete();

            if ($file !== null) {
                $file->delete();
            }
        });

        if ($file !== null) {
            $this->storage->delete($file->storage_key);
        }
    }
}
