<?php

namespace App\Domain\Recruitment\Support;

use App\Models\User;

/**
 * Canonical candidate document types and per-role sensitivity rules.
 */
final class DocumentTypeCatalog
{
    public const PASSPORT = 'passport';

    public const NATIONAL_ID = 'national_id';

    public const PHOTO = 'photo';

    public const GAMCA_MEDICAL = 'gamca_medical';

    public const POLICE_CLEARANCE = 'police_clearance';

    public const VISA = 'visa';

    public const TRAINING_CERTIFICATE = 'training_certificate';

    public const BMET_CARD = 'bmet_card';

    public const FLIGHT_TICKET = 'flight_ticket';

    public const CV = 'cv';

    public const OTHER = 'other';

    /** @var list<string> */
    public const MEDICAL_TYPES = [
        self::GAMCA_MEDICAL,
    ];

    /** @var list<string> */
    public const PROCESSING_TYPES = [
        self::POLICE_CLEARANCE,
        self::VISA,
        self::BMET_CARD,
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::PASSPORT,
            self::NATIONAL_ID,
            self::PHOTO,
            self::GAMCA_MEDICAL,
            self::POLICE_CLEARANCE,
            self::VISA,
            self::TRAINING_CERTIFICATE,
            self::BMET_CARD,
            self::FLIGHT_TICKET,
            self::CV,
            self::OTHER,
        ];
    }

    /**
     * Access matrix:
     * - Medical docs (gamca_medical): requires `documents.verify` or `processing.view` (Agency Admin, Processing Officer).
     * - Processing docs (police_clearance, visa, bmet_card): requires `documents.verify`, `processing.view`, or `pipeline.view`
     *   (Agency Admin, Processing Officer, Recruiter — blocked for Field Agent).
     * - Standard intake docs (passport, national_id, photo, training_certificate, flight_ticket, cv, other):
     *   any user holding `documents.view` / `documents.upload`.
     */
    public static function canUserAccess(User $user, string $documentType): bool
    {
        if (in_array($documentType, self::MEDICAL_TYPES, true)) {
            return $user->can('documents.verify') || $user->can('processing.view');
        }

        if (in_array($documentType, self::PROCESSING_TYPES, true)) {
            return $user->can('documents.verify')
                || $user->can('processing.view')
                || $user->can('pipeline.view');
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public static function accessibleTypesFor(User $user): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $type): bool => self::canUserAccess($user, $type),
        ));
    }
}
