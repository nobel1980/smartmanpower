<?php

namespace App\Support\Storage\Contracts;

use App\Support\Storage\ScanResult;

interface VirusScanner
{
    public function scan(string $content, string $filename): ScanResult;
}
