<?php

namespace App\Domain\Processing\Support;

/**
 * Canonical processing task types, statuses, and default titles.
 */
final class ProcessingTaskCatalog
{
    public const TYPE_PASSPORT = 'passport';

    public const TYPE_GAMCA_MEDICAL = 'gamca_medical';

    public const TYPE_VISA_APPLICATION = 'visa_application';

    public const TYPE_TRAINING = 'training';

    public const TYPE_FINGERPRINT = 'fingerprint';

    public const TYPE_BMET_CLEARANCE = 'bmet_clearance';

    public const TYPE_MANPOWER_CARD = 'manpower_card';

    public const TYPE_FLIGHT_TICKET = 'flight_ticket';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_PASSPORT,
        self::TYPE_GAMCA_MEDICAL,
        self::TYPE_VISA_APPLICATION,
        self::TYPE_TRAINING,
        self::TYPE_FINGERPRINT,
        self::TYPE_BMET_CLEARANCE,
        self::TYPE_MANPOWER_CARD,
        self::TYPE_FLIGHT_TICKET,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_PASSED = 'passed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_SUBMITTED,
        self::STATUS_PASSED,
        self::STATUS_APPROVED,
        self::STATUS_ISSUED,
        self::STATUS_FAILED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    public const COMPLETION_STATUSES = [
        self::STATUS_PASSED,
        self::STATUS_APPROVED,
        self::STATUS_ISSUED,
    ];

    public static function defaultTitle(string $taskType): string
    {
        return match ($taskType) {
            self::TYPE_PASSPORT => 'Passport custody & verification',
            self::TYPE_GAMCA_MEDICAL => 'GAMCA / Wafid medical examination',
            self::TYPE_VISA_APPLICATION => 'Visa application & stamping',
            self::TYPE_TRAINING => 'Pre-departure orientation training',
            self::TYPE_FINGERPRINT => 'Biometric fingerprint enrollment',
            self::TYPE_BMET_CLEARANCE => 'BMET clearance',
            self::TYPE_MANPOWER_CARD => 'Smart manpower card',
            self::TYPE_FLIGHT_TICKET => 'Flight ticket issuance',
            default => ucfirst(str_replace('_', ' ', $taskType)),
        };
    }
}
