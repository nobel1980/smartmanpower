<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Candidate;
use App\Support\Crypto\BlindIndexer;
use App\Support\Tenancy\TenantContext;

final class FindCandidateDuplicates
{
    public function __construct(
        private readonly BlindIndexer $indexer,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return list<array{id: string, candidate_code: string, full_name: string, reasons: list<string>}>
     */
    public function execute(?string $passportNo = null, ?string $phone = null, ?string $ignoreCandidateId = null): array
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            return [];
        }

        $passportBidx = null;
        if (is_string($passportNo) && trim($passportNo) !== '') {
            $normalizedPassport = $this->indexer->normalizePassport($passportNo);
            if ($normalizedPassport !== '') {
                $passportBidx = $this->indexer->hash($tenantId, 'passport_no', $normalizedPassport);
            }
        }

        $phoneNormalized = null;
        if (is_string($phone) && trim($phone) !== '') {
            $normalizedPhone = $this->indexer->normalizePhone($phone);
            if ($normalizedPhone !== '') {
                $phoneNormalized = $normalizedPhone;
            }
        }

        if ($passportBidx === null && $phoneNormalized === null) {
            return [];
        }

        $query = Candidate::query();

        if ($ignoreCandidateId !== null) {
            $query->where('id', '!=', $ignoreCandidateId);
        }

        $query->where(function ($builder) use ($passportBidx, $phoneNormalized): void {
            if ($passportBidx !== null) {
                $builder->orWhere('passport_no_bidx', $passportBidx);
            }

            if ($phoneNormalized !== null) {
                $builder->orWhere('phone_normalized', $phoneNormalized);
            }
        });

        $matches = [];

        /** @var Candidate $candidate */
        foreach ($query->limit(10)->get() as $candidate) {
            $reasons = [];

            if ($passportBidx !== null && $candidate->passport_no_bidx === $passportBidx) {
                $reasons[] = 'passport_no';
            }

            if ($phoneNormalized !== null && $candidate->phone_normalized === $phoneNormalized) {
                $reasons[] = 'phone';
            }

            $matches[] = [
                'id' => $candidate->id,
                'candidate_code' => $candidate->candidate_code,
                'full_name' => $candidate->full_name,
                'reasons' => $reasons,
            ];
        }

        return $matches;
    }
}
