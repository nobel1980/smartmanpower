<?php

namespace App\Support\Http;

use Illuminate\Support\Str;

/**
 * Container-scoped HTTP/job metadata attached to audit log entries and logs.
 */
final class RequestContext
{
    private ?string $requestId = null;

    private ?string $ipAddress = null;

    private ?string $userAgent = null;

    public function set(string $requestId, ?string $ipAddress, ?string $userAgent): void
    {
        $this->requestId = $requestId;
        $this->ipAddress = $ipAddress;
        $this->userAgent = $userAgent;
    }

    public function requestId(): string
    {
        if ($this->requestId === null) {
            $this->requestId = (string) Str::uuid();
        }

        return $this->requestId;
    }

    public function ipAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    public function clear(): void
    {
        $this->requestId = null;
        $this->ipAddress = null;
        $this->userAgent = null;
    }
}
