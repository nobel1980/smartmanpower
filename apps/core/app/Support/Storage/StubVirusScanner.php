<?php

namespace App\Support\Storage;

use App\Support\Storage\Contracts\VirusScanner;

/**
 * Local/CI virus scanner hook that recognizes the standard EICAR test signature
 * so quarantine behavior can be tested deterministically without ClamAV.
 */
final class StubVirusScanner implements VirusScanner
{
    private const EICAR_SIGNATURE = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    private const ALT_SIGNATURE = 'EICAR-TEST-SIGNATURE';

    public function scan(string $content, string $filename): ScanResult
    {
        if (str_contains($content, self::EICAR_SIGNATURE) || str_contains($content, self::ALT_SIGNATURE)) {
            return new ScanResult(
                status: ScanResult::STATUS_INFECTED,
                engine: 'stub',
                message: 'Eicar-Test-Signature FOUND',
            );
        }

        return new ScanResult(
            status: ScanResult::STATUS_CLEAN,
            engine: 'stub',
            message: 'OK',
        );
    }
}
