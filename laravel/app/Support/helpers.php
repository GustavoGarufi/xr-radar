<?php

use Carbon\CarbonImmutable;

function radar_now(): CarbonImmutable
{
    $clock = config('radar.clock');

    return $clock
        ? CarbonImmutable::parse($clock)->utc()
        : CarbonImmutable::now('UTC');
}
