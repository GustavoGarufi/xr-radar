<?php

namespace App\Services;

class ResponseValidator
{
    public function search(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        foreach (['acquired_at', 'topic', 'mode', 'page', 'per_page', 'items', 'rejected_count', 'incomplete_results', 'capped', 'has_more'] as $field) {
            if (! array_key_exists($field, $body)) {
                throw new CollectorException('invalid_contract', 'Search response is missing '.$field.'.', false);
            }
        }
        if (! is_array($body['items']) || count($body['items']) > (int) $expected['per_page']) {
            throw new CollectorException('invalid_contract', 'Search item count is invalid.', false);
        }
        foreach ($body['items'] as $item) {
            $this->repository($item);
        }
        if (! array_key_exists('rejected', $body)) {
            $body['rejected'] = [];
        }
        if (! is_array($body['rejected'])) {
            throw new CollectorException('invalid_contract', 'Search rejected list is invalid.', false);
        }
        foreach ($body['rejected'] as $row) {
            if (! is_array($row) || ! is_string($row['reason'] ?? null) || $row['reason'] === '') {
                throw new CollectorException('invalid_contract', 'Search rejected row is invalid.', false);
            }
        }

        return $body;
    }

    public function repository(array $item, ?string $expectedId = null): array
    {
        foreach (['external_id', 'full_name', 'html_url', 'visibility', 'created_at'] as $field) {
            if (! array_key_exists($field, $item)) {
                throw new CollectorException('invalid_contract', 'Repository record is missing '.$field.'.', false);
            }
        }
        if (! preg_match('/^[0-9]+$/', (string) $item['external_id'])) {
            throw new CollectorException('invalid_contract', 'Repository ID must be a decimal string.', false);
        }
        if ($expectedId !== null && (string) $item['external_id'] !== $expectedId) {
            throw new CollectorException('identity_mismatch', 'Repository identity did not match the request.', false);
        }
        if (! is_string($item['html_url']) || ! str_starts_with($item['html_url'], 'https://github.com/')) {
            throw new CollectorException('invalid_contract', 'Repository URL is not a canonical GitHub URL.', false);
        }
        foreach (['stars', 'forks', 'open_issues'] as $count) {
            if (array_key_exists($count, $item) && $item[$count] !== null && ! is_int($item[$count])) {
                throw new CollectorException('invalid_contract', 'Repository counts must be integers or null.', false);
            }
        }

        return $item;
    }

    public function releases(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Release response identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null) || count($body['items']) > 10) {
            throw new CollectorException('invalid_contract', 'Release item count is invalid.', false);
        }

        return $body;
    }

    public function languages(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Language response identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Language item list is invalid.', false);
        }
        foreach ($body['items'] as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null) || $item['name'] === '') {
                throw new CollectorException('invalid_contract', 'Language name is invalid.', false);
            }
            if (! isset($item['bytes']) || ! is_int($item['bytes']) || $item['bytes'] < 0) {
                throw new CollectorException('invalid_contract', 'Language bytes must be a non-negative integer.', false);
            }
        }

        return $body;
    }

    public function issues(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Issue response identity did not match.', false);
        }
        if (! is_string($body['full_name'] ?? null) || $body['full_name'] === '') {
            throw new CollectorException('invalid_contract', 'Issue response is missing full_name.', false);
        }
        foreach (['open_issues', 'open_bugs'] as $count) {
            if (! array_key_exists($count, $body)) {
                throw new CollectorException('invalid_contract', 'Issue response is missing '.$count.'.', false);
            }
            if ($body[$count] !== null && ! is_int($body[$count])) {
                throw new CollectorException('invalid_contract', 'Issue counts must be integers or null.', false);
            }
        }

        return $body;
    }

    public function webxr(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        foreach (['title', 'published_on', 'source_url'] as $field) {
            if (empty($body[$field])) {
                throw new CollectorException('invalid_contract', 'WebXR response is missing '.$field.'.', false);
            }
        }

        return $body;
    }

    public function echoIdsPublic(array $body, array $expected): void
    {
        $this->echoIds($body, $expected);
    }

    private function echoIds(array $body, array $expected): void
    {
        if (($body['run_id'] ?? null) !== $expected['run_id'] || ($body['unit_id'] ?? null) !== $expected['unit_id']) {
            throw new CollectorException('invalid_contract', 'Collector response IDs did not match the request.', false);
        }
    }
}
