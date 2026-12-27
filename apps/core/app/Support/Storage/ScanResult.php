<?php

namespace App\Support\Storage;

final readonly class ScanResult
{
    public const STATUS_CLEAN = 'clean';

    public const STATUS_INFECTED = 'infected';

    public const STATUS_ERROR = 'scan_error';

    public function __construct(
        public string $status,
        public string $engine,
        public ?string $message = null,
    ) {}

    public function isInfected(): bool
    {
        return $this->status === self::STATUS_INFECTED;
    }

    public function isClean(): bool
    {
        return $this->status === self::STATUS_CLEAN;
    }
}
