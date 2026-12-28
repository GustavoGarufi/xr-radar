<?php

namespace App\Services;

use App\Models\Topic;

class RelevanceClassifier
{
    /**
     * @param  array<string, mixed>  $item
     * @return array{accepted: bool, reason: ?string, signals: list<string>}
     */
    public function evaluate(array $item): array
    {
        if (($item['visibility'] ?? 'public') !== 'public') {
            return ['accepted' => false, 'reason' => 'private', 'signals' => []];
        }
        if (! empty($item['fork'])) {
            return ['accepted' => false, 'reason' => 'fork', 'signals' => []];
        }
        if (! empty($item['archived'])) {
            return ['accepted' => false, 'reason' => 'archived', 'signals' => []];
        }

        $signals = $this->signals($item);
        if ($signals === []) {
            return ['accepted' => false, 'reason' => 'insufficient_relevance', 'signals' => []];
        }

        return ['accepted' => true, 'reason' => null, 'signals' => $signals];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function signals(array $item): array
    {
        $signals = [];
        $enabled = Topic::query()->where('enabled', true)->pluck('slug')->all();
        $topics = array_map('strval', $item['topics'] ?? []);
        foreach ($topics as $topic) {
            if (in_array($topic, $enabled, true) || in_array($topic, $this->xrTopics(), true)) {
                $signals[] = 'topic:'.$topic;
            }
        }

        $name = strtolower((string) ($item['name'] ?? ''));
        $fullName = strtolower((string) ($item['full_name'] ?? ''));
        $description = strtolower((string) ($item['description'] ?? ''));
        foreach ($this->xrTerms() as $term) {
            if ($name !== '' && $this->containsTerm($name, $term)) {
                $signals[] = 'name:'.$term;
            }
            if ($fullName !== '' && $this->containsTerm($fullName, $term)) {
                $signals[] = 'full_name:'.$term;
            }
        }
        foreach ($this->strongXrTerms() as $term) {
            if ($description !== '' && $this->containsTerm($description, $term)) {
                $signals[] = 'description:'.$term;
            }
        }

        $language = strtolower((string) ($item['language'] ?? ''));
        foreach ($this->technologyTerms() as $term) {
            if ($language !== '' && $this->containsTerm($language, $term)) {
                $signals[] = 'language:'.$term;
            }
        }

        return array_values(array_unique($signals));
    }

    /**
     * @return list<string>
     */
    public function xrTopics(): array
    {
        return ['vr', 'virtual-reality', 'vrchat', 'augmented-reality', 'mixed-reality', 'openxr', 'webxr', 'hand-tracking', 'ar', 'xr'];
    }

    /**
     * @return list<string>
     */
    private function xrTerms(): array
    {
        return array_merge($this->strongXrTerms(), ['xr', 'vr']);
    }

    /**
     * @return list<string>
     */
    private function strongXrTerms(): array
    {
        return [
            'webxr',
            'openxr',
            'vrchat',
            'virtual reality',
            'augmented reality',
            'mixed reality',
            'hand tracking',
            'hand-tracking',
        ];
    }

    /**
     * @return list<string>
     */
    private function technologyTerms(): array
    {
        return ['webxr'];
    }

    private function containsTerm(string $text, string $term): bool
    {
        if (str_contains($term, ' ') || str_contains($term, '-')) {
            return str_contains($text, $term);
        }

        return (bool) preg_match('/(?<![a-z0-9])'.preg_quote($term, '/').'(?![a-z0-9])/', $text);
    }
}
