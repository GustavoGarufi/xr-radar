<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class DisplaySettings
{
    public const DEFAULT_DATE_FORMAT = 'd/m/Y';

    /**
     * @var array<string, string>
     */
    public const DATE_FORMATS = [
        'd/m/Y' => 'DD/MM/YYYY',
        'Y-m-d' => 'YYYY-MM-DD',
        'm/d/Y' => 'MM/DD/YYYY',
    ];

    public function dateFormat(): string
    {
        $stored = $this->read()['date_format'] ?? config('radar.date_format', self::DEFAULT_DATE_FORMAT);

        return array_key_exists((string) $stored, self::DATE_FORMATS)
            ? (string) $stored
            : self::DEFAULT_DATE_FORMAT;
    }

    public function saveDateFormat(string $format): void
    {
        if (! array_key_exists($format, self::DATE_FORMATS)) {
            throw ValidationException::withMessages([
                'date_format' => 'Choose a supported public date format.',
            ]);
        }

        $path = $this->path();
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw ValidationException::withMessages([
                'date_format' => 'The date format setting could not be saved.',
            ]);
        }

        $payload = json_encode(['date_format' => $format], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($payload === false || file_put_contents($path, $payload."\n", LOCK_EX) === false) {
            throw ValidationException::withMessages([
                'date_format' => 'The date format setting could not be saved.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function read(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function path(): string
    {
        return storage_path('app/radar-display.json');
    }
}
