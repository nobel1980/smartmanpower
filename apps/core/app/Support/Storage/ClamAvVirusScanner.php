<?php

namespace App\Support\Storage;

use App\Support\Storage\Contracts\VirusScanner;

/**
 * ClamAV TCP INSTREAM virus scanner adapter for production deployments.
 */
final class ClamAvVirusScanner implements VirusScanner
{
    public function __construct(
        private readonly string $host,
        private readonly int $port = 3310,
        private readonly int $timeout = 10,
    ) {}

    public function scan(string $content, string $filename): ScanResult
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);

        if ($socket === false) {
            return new ScanResult(
                status: ScanResult::STATUS_ERROR,
                engine: 'clamav',
                message: "Connection failed ({$errno}): {$errstr}",
            );
        }

        try {
            stream_set_timeout($socket, $this->timeout);
            fwrite($socket, "zINSTREAM\0");

            $length = strlen($content);
            $offset = 0;
            $chunkSize = 8192;

            while ($offset < $length) {
                $chunk = substr($content, $offset, $chunkSize);
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
                $offset += $chunkSize;
            }

            fwrite($socket, pack('N', 0));

            $response = trim((string) stream_get_contents($socket));
        } finally {
            fclose($socket);
        }

        if (str_contains($response, 'FOUND')) {
            return new ScanResult(
                status: ScanResult::STATUS_INFECTED,
                engine: 'clamav',
                message: mb_substr($response, 0, 480),
            );
        }

        if (str_ends_with($response, 'OK')) {
            return new ScanResult(
                status: ScanResult::STATUS_CLEAN,
                engine: 'clamav',
                message: 'OK',
            );
        }

        return new ScanResult(
            status: ScanResult::STATUS_ERROR,
            engine: 'clamav',
            message: mb_substr($response !== '' ? $response : 'Empty ClamAV response', 0, 480),
        );
    }
}
