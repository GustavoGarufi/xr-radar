<?php

namespace App\Services;

class LicenseClassifier
{
    public function status(?string $spdx): string
    {
        if ($spdx === null || $spdx === '') {
            return 'missing';
        }

        return in_array($spdx, config('radar.license_allowlist'), true) ? 'recognized' : 'unrecognized';
    }
}
