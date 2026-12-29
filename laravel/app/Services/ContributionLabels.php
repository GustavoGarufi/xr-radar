<?php

namespace App\Services;

class ContributionLabels
{
    /**
     * @var array<string, list<string>>
     */
    public const TYPES = [
        'beginner' => ['good first issue', 'good first issues', 'beginner', 'beginner friendly', 'easy', 'easy fix', 'first timers only'],
        'help_wanted' => ['help wanted'],
        'documentation' => ['documentation', 'docs', 'doc'],
        'testing' => ['testing', 'tests', 'test'],
        'bug' => ['bug', 'bugs'],
    ];

    public static function normalize(string $label): string
    {
        $normalized = strtolower(str_replace(['-', '_'], ' ', $label));

        return trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);
    }

    /**
     * @param  list<string>  $labels
     * @return list<string>
     */
    public static function types(array $labels): array
    {
        $found = [];
        foreach ($labels as $label) {
            $normalized = self::normalize((string) $label);
            foreach (self::TYPES as $type => $aliases) {
                if (in_array($normalized, $aliases, true) && ! in_array($type, $found, true)) {
                    $found[] = $type;
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $labels
     */
    public static function isOpportunity(array $labels): bool
    {
        return self::types($labels) !== [];
    }

    /**
     * @param  list<string>  $labels
     */
    public static function inferredDifficulty(array $labels): string
    {
        $types = self::types($labels);
        if (in_array('beginner', $types, true)) {
            return 'beginner';
        }
        if (in_array('help_wanted', $types, true) || in_array('documentation', $types, true) || in_array('testing', $types, true)) {
            return 'intermediate';
        }
        if (in_array('bug', $types, true)) {
            return 'unknown';
        }

        return 'unknown';
    }

    /**
     * @param  list<string>  $labels
     */
    public static function inferredEffort(array $labels): string
    {
        $types = self::types($labels);
        if (in_array('beginner', $types, true) || in_array('documentation', $types, true)) {
            return 'small';
        }
        if (in_array('testing', $types, true) || in_array('help_wanted', $types, true)) {
            return 'medium';
        }

        return 'unknown';
    }
}
