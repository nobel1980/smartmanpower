<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;

final class CandidateDocumentPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('documents.view');
    }

    public function view(mixed $user, CandidateDocument $document): bool
    {
        return $user instanceof User
            && $user->tenant_id === $document->tenant_id
            && $user->can('documents.view')
            && DocumentTypeCatalog::canUserAccess($user, $document->document_type);
    }

    public function upload(mixed $user, Candidate $candidate): bool
    {
        return $user instanceof User
            && $user->tenant_id === $candidate->tenant_id
            && $user->can('documents.upload');
    }

    public function download(mixed $user, CandidateDocument $document): bool
    {
        return $this->view($user, $document);
    }

    public function verify(mixed $user, CandidateDocument $document): bool
    {
        return $user instanceof User
            && $user->tenant_id === $document->tenant_id
            && $user->can('documents.verify');
    }

    public function delete(mixed $user, CandidateDocument $document): bool
    {
        return $user instanceof User
            && $user->tenant_id === $document->tenant_id
            && $user->can('documents.delete');
    }
}
