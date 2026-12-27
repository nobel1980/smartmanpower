<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Candidate;
use App\Models\User;
use App\Support\Crypto\BlindIndexer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateCandidate
{
    public function __construct(
        private readonly BlindIndexer $indexer,
        private readonly FindCandidateDuplicates $findDuplicates,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): Candidate
    {
        $tenantId = $this->tenantContext->id() ?? '';
        $allowDuplicatePhone = (bool) ($data['allow_duplicate_phone'] ?? false);
        /** @var list<array<string, mixed>> $skills */
        $skills = is_array($data['skills'] ?? null) ? $data['skills'] : [];
        /** @var list<array<string, mixed>> $experiences */
        $experiences = is_array($data['experiences'] ?? null) ? $data['experiences'] : [];

        $passportRaw = is_string($data['passport_no'] ?? null) ? $data['passport_no'] : null;
        $nidRaw = is_string($data['national_id'] ?? null) ? $data['national_id'] : null;
        $phoneRaw = (string) ($data['phone'] ?? '');

        $duplicates = $this->findDuplicates->execute($passportRaw, $phoneRaw);
        $errors = [];

        foreach ($duplicates as $match) {
            if (in_array('passport_no', $match['reasons'], true)) {
                $errors['passport_no'] = ["A candidate with this passport number already exists ({$match['candidate_code']})."];
            }
            if (! $allowDuplicatePhone && in_array('phone', $match['reasons'], true)) {
                $errors['phone'] = ["A candidate with this phone number already exists ({$match['candidate_code']})."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        unset($data['passport_no'], $data['national_id'], $data['allow_duplicate_phone'], $data['skills'], $data['experiences']);

        $data['phone_normalized'] = $this->indexer->normalizePhone($phoneRaw);
        $data['candidate_code'] = is_string($data['candidate_code'] ?? null) && $data['candidate_code'] !== ''
            ? $data['candidate_code']
            : 'CND-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));
        $data['created_by'] = $actor?->id;

        if ($passportRaw !== null && trim($passportRaw) !== '') {
            $normalizedPassport = $this->indexer->normalizePassport($passportRaw);
            $data['passport_no_encrypted'] = $normalizedPassport;
            $data['passport_no_bidx'] = $this->indexer->hash($tenantId, 'passport_no', $normalizedPassport);
            $data['passport_no_last4'] = $this->indexer->last4($normalizedPassport);
        }

        if ($nidRaw !== null && trim($nidRaw) !== '') {
            $normalizedNid = $this->indexer->normalizeNationalId($nidRaw);
            $data['national_id_encrypted'] = $normalizedNid;
            $data['national_id_bidx'] = $this->indexer->hash($tenantId, 'national_id', $normalizedNid);
            $data['national_id_last4'] = $this->indexer->last4($normalizedNid);
        }

        return DB::transaction(function () use ($data, $skills, $experiences): Candidate {
            /** @var Candidate $candidate */
            $candidate = Candidate::query()->create($data);

            foreach ($skills as $skill) {
                $candidate->skills()->create([
                    'tenant_id' => $candidate->tenant_id,
                    'name' => $skill['name'],
                    'level' => $skill['level'] ?? null,
                    'years_of_experience' => $skill['years_of_experience'] ?? null,
                ]);
            }

            foreach ($experiences as $exp) {
                $candidate->experiences()->create([
                    'tenant_id' => $candidate->tenant_id,
                    'job_title' => $exp['job_title'],
                    'employer_name' => $exp['employer_name'] ?? null,
                    'country' => $exp['country'] ?? null,
                    'start_date' => $exp['start_date'] ?? null,
                    'end_date' => $exp['end_date'] ?? null,
                    'description' => $exp['description'] ?? null,
                ]);
            }

            return $candidate->load(['branch', 'subAgent', 'skills', 'experiences']);
        });
    }
}
