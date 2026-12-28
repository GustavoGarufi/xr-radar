<?php

use App\Services\DisplaySettings;
use Carbon\CarbonImmutable;

function radar_now(): CarbonImmutable
{
    $clock = config('radar.clock');

    return $clock
        ? CarbonImmutable::parse($clock)->utc()
        : CarbonImmutable::now('UTC');
}

function radar_date_format(): string
{
    return app(DisplaySettings::class)->dateFormat();
}

function radar_date(mixed $value, string $empty = ''): string
{
    if ($value === null || $value === '') {
        return $empty;
    }

    try {
        if ($value instanceof \DateTimeInterface) {
            $date = CarbonImmutable::instance(\DateTimeImmutable::createFromInterface($value));
        } else {
            $date = CarbonImmutable::parse((string) $value, 'UTC');
        }

        return $date->utc()->format(radar_date_format());
    } catch (\Throwable) {
        return $empty !== '' ? $empty : (string) $value;
    }
}
