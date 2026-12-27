<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Candidate;
use App\Support\Crypto\BlindIndexer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateCandidate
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
    public function execute(Candidate $candidate, array $data): Candidate
    {
        $tenantId = $this->tenantContext->id() ?? $candidate->tenant_id;
        $allowDuplicatePhone = (bool) ($data['allow_duplicate_phone'] ?? false);
        $hasSkills = array_key_exists('skills', $data);
        $hasExperiences = array_key_exists('experiences', $data);
        /** @var list<array<string, mixed>> $skills */
        $skills = $hasSkills && is_array($data['skills']) ? $data['skills'] : [];
        /** @var list<array<string, mixed>> $experiences */
        $experiences = $hasExperiences && is_array($data['experiences']) ? $data['experiences'] : [];

        $hasPassport = array_key_exists('passport_no', $data);
        $hasNid = array_key_exists('national_id', $data);
        $hasPhone = array_key_exists('phone', $data);

        $passportRaw = $hasPassport && is_string($data['passport_no']) ? $data['passport_no'] : null;
        $phoneRaw = $hasPhone && is_string($data['phone']) ? $data['phone'] : null;

        $duplicates = $this->findDuplicates->execute($passportRaw, $phoneRaw, $candidate->id);
        $errors = [];

        foreach ($duplicates as $match) {
            if ($hasPassport && in_array('passport_no', $match['reasons'], true)) {
                $errors['passport_no'] = ["A candidate with this passport number already exists ({$match['candidate_code']})."];
            }
            if ($hasPhone && ! $allowDuplicatePhone && in_array('phone', $match['reasons'], true)) {
                $errors['phone'] = ["A candidate with this phone number already exists ({$match['candidate_code']})."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        unset($data['passport_no'], $data['national_id'], $data['allow_duplicate_phone'], $data['skills'], $data['experiences']);

        if ($hasPhone && $phoneRaw !== null) {
            $data['phone_normalized'] = $this->indexer->normalizePhone($phoneRaw);
        }

        if ($hasPassport) {
            if ($passportRaw !== null && trim($passportRaw) !== '') {
                $normalizedPassport = $this->indexer->normalizePassport($passportRaw);
                $data['passport_no_encrypted'] = $normalizedPassport;
                $data['passport_no_bidx'] = $this->indexer->hash($tenantId, 'passport_no', $normalizedPassport);
                $data['passport_no_last4'] = $this->indexer->last4($normalizedPassport);
            } else {
                $data['passport_no_encrypted'] = null;
                $data['passport_no_bidx'] = null;
                $data['passport_no_last4'] = null;
            }
        }

        if ($hasNid) {
            $nidRaw = is_string($data['national_id']) ? $data['national_id'] : null;
            if ($nidRaw !== null && trim($nidRaw) !== '') {
                $normalizedNid = $this->indexer->normalizeNationalId($nidRaw);
                $data['national_id_encrypted'] = $normalizedNid;
                $data['national_id_bidx'] = $this->indexer->hash($tenantId, 'national_id', $normalizedNid);
                $data['national_id_last4'] = $this->indexer->last4($normalizedNid);
            } else {
                $data['national_id_encrypted'] = null;
                $data['national_id_bidx'] = null;
                $data['national_id_last4'] = null;
            }
        }

        return DB::transaction(function () use ($candidate, $data, $hasSkills, $skills, $hasExperiences, $experiences): Candidate {
            if ($data !== []) {
                $candidate->update($data);
            }

            if ($hasSkills) {
                $candidate->skills()->delete();
                foreach ($skills as $skill) {
                    $candidate->skills()->create([
                        'tenant_id' => $candidate->tenant_id,
                        'name' => $skill['name'],
                        'level' => $skill['level'] ?? null,
                        'years_of_experience' => $skill['years_of_experience'] ?? null,
                    ]);
                }
            }

            if ($hasExperiences) {
                $candidate->experiences()->delete();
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
            }

            return $candidate->load(['branch', 'subAgent', 'skills', 'experiences']);
        });
    }
}
