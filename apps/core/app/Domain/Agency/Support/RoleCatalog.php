<?php

namespace App\Domain\Agency\Support;

/**
 * Canonical tenant-scoped role names and permission catalog.
 */
final class RoleCatalog
{
    public const AGENCY_ADMIN = 'Agency Admin';

    public const RECRUITER = 'Recruiter';

    public const PROCESSING_OFFICER = 'Processing Officer';

    public const ACCOUNTANT = 'Accountant';

    public const FIELD_AGENT = 'Field Agent';

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return [
            'branches.view',
            'branches.manage',
            'users.view',
            'users.manage',
            'roles.view',
            'roles.manage',
            'settings.view',
            'settings.manage',
            'candidates.view',
            'candidates.create',
            'candidates.update',
            'candidates.delete',
            'documents.view',
            'documents.upload',
            'documents.verify',
            'documents.delete',
            'demands.view',
            'demands.manage',
            'pipeline.view',
            'pipeline.transition',
            'pipeline.configure',
            'processing.view',
            'processing.manage',
            'finance.view',
            'finance.manage',
            'reports.view',
            'audit_logs.view',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rolePermissions(): array
    {
        return [
            self::AGENCY_ADMIN => self::allPermissions(),
            self::RECRUITER => [
                'branches.view',
                'candidates.view',
                'candidates.create',
                'candidates.update',
                'documents.view',
                'documents.upload',
                'demands.view',
                'demands.manage',
                'pipeline.view',
                'pipeline.transition',
                'reports.view',
            ],
            self::PROCESSING_OFFICER => [
                'branches.view',
                'candidates.view',
                'documents.view',
                'documents.upload',
                'documents.verify',
                'pipeline.view',
                'pipeline.transition',
                'processing.view',
                'processing.manage',
                'reports.view',
            ],
            self::ACCOUNTANT => [
                'branches.view',
                'candidates.view',
                'finance.view',
                'finance.manage',
                'reports.view',
            ],
            self::FIELD_AGENT => [
                'branches.view',
                'candidates.view',
                'candidates.create',
                'documents.view',
                'documents.upload',
            ],
        ];
    }
}
