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
        if (array_key_exists('owner_external_id', $item) && $item['owner_external_id'] !== null && ! preg_match('/^[0-9]+$/', (string) $item['owner_external_id'])) {
            throw new CollectorException('invalid_contract', 'Owner ID must be a decimal string.', false);
        }
        if (array_key_exists('owner_type', $item) && $item['owner_type'] !== null && ! in_array($item['owner_type'], ['User', 'Organization', 'Bot'], true)) {
            throw new CollectorException('invalid_contract', 'Owner type must be User, Organization, or Bot.', false);
        }

        return $item;
    }

    public function releases(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Release response identity did not match.', false);
        }
        $maxItems = max(1, (int) ($expected['per_page'] ?? 100)) * max(1, (int) ($expected['max_pages'] ?? 1));
        if (! is_array($body['items'] ?? null) || count($body['items']) > $maxItems) {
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

    public function issueList(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Issue list identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Issue list items are invalid.', false);
        }
        foreach ($body['items'] as $item) {
            if (! is_array($item) || ! preg_match('/^[0-9]+$/', (string) ($item['external_id'] ?? ''))) {
                throw new CollectorException('invalid_contract', 'Issue ID must be a decimal string.', false);
            }
            if (isset($item['pull_request'])) {
                throw new CollectorException('invalid_contract', 'Pull requests must not appear in the issue list.', false);
            }
            if (! isset($item['number']) || ! is_int($item['number']) || $item['number'] < 1) {
                throw new CollectorException('invalid_contract', 'Issue number is invalid.', false);
            }
            if (! is_string($item['html_url'] ?? null) || ! str_contains($item['html_url'], '/issues/')) {
                throw new CollectorException('invalid_contract', 'Issue URL is invalid.', false);
            }
        }

        return $body;
    }

    public function forks(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Fork list identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Fork list items are invalid.', false);
        }
        foreach ($body['items'] as $item) {
            if (! is_array($item) || ! preg_match('/^[0-9]+$/', (string) ($item['external_id'] ?? ''))) {
                throw new CollectorException('invalid_contract', 'Fork ID must be a decimal string.', false);
            }
            if (! is_string($item['html_url'] ?? null) || ! str_starts_with($item['html_url'], 'https://github.com/')) {
                throw new CollectorException('invalid_contract', 'Fork URL is invalid.', false);
            }
        }

        return $body;
    }

    public function pulls(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Pull request identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Pull request items are invalid.', false);
        }
        foreach ($body['items'] as $item) {
            if (! is_array($item) || ! preg_match('/^[0-9]+$/', (string) ($item['external_id'] ?? ''))) {
                throw new CollectorException('invalid_contract', 'Pull request ID must be a decimal string.', false);
            }
            if (! is_string($item['html_url'] ?? null) || ! str_contains($item['html_url'], '/pull/')) {
                throw new CollectorException('invalid_contract', 'Pull request URL is invalid.', false);
            }
        }

        return $body;
    }

    public function communityProfile(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Community profile identity did not match.', false);
        }
        if (! array_key_exists('available', $body) || ! is_bool($body['available'])) {
            throw new CollectorException('invalid_contract', 'Community profile availability flag is missing.', false);
        }
        if (array_key_exists('health_percentage', $body) && $body['health_percentage'] !== null && ! is_int($body['health_percentage'])) {
            throw new CollectorException('invalid_contract', 'Community health percentage must be an integer or null.', false);
        }

        return $body;
    }

    public function compatibility(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Compatibility response identity did not match.', false);
        }
        if (! array_key_exists('available', $body) || ! is_bool($body['available'])) {
            throw new CollectorException('invalid_contract', 'Compatibility availability flag is missing.', false);
        }
        if (! is_array($body['facts'] ?? null) || ! is_array($body['sources'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Compatibility facts or sources are invalid.', false);
        }
        $requestCount = $body['request_count'] ?? null;
        if (! is_int($requestCount) || $requestCount < 1 || $requestCount > 3) {
            throw new CollectorException('invalid_contract', 'Compatibility request count must be between 1 and 3.', false);
        }
        foreach ($body['facts'] as $fact) {
            if (! is_array($fact) || ! is_string($fact['source_path'] ?? null) || $fact['source_path'] === '') {
                throw new CollectorException('invalid_contract', 'A compatibility fact must cite a stored source path.', false);
            }
            if (! is_string($fact['source_url'] ?? null) || ! str_starts_with($fact['source_url'], 'https://github.com/')) {
                throw new CollectorException('invalid_contract', 'A compatibility fact source URL is invalid.', false);
            }
            if (! is_string($fact['excerpt'] ?? null) || $fact['excerpt'] === '') {
                throw new CollectorException('invalid_contract', 'A compatibility fact excerpt is missing.', false);
            }
        }

        return $body;
    }

    public function contributors(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['external_id'] ?? null) !== $expected['external_id']) {
            throw new CollectorException('identity_mismatch', 'Contributor response identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Contributor item list is invalid.', false);
        }
        if (! array_key_exists('available', $body) || ! is_bool($body['available'])) {
            throw new CollectorException('invalid_contract', 'Contributor availability flag is missing.', false);
        }
        if (array_key_exists('anonymous_remainder', $body) && $body['anonymous_remainder'] !== null && ! is_int($body['anonymous_remainder'])) {
            throw new CollectorException('invalid_contract', 'Anonymous remainder must be an integer or null.', false);
        }
        foreach ($body['items'] as $item) {
            if (! is_array($item) || ! preg_match('/^[0-9]+$/', (string) ($item['account_external_id'] ?? ''))) {
                throw new CollectorException('invalid_contract', 'Contributor account ID must be a decimal string.', false);
            }
            if (! is_string($item['login'] ?? null) || $item['login'] === '') {
                throw new CollectorException('invalid_contract', 'Contributor login is invalid.', false);
            }
            if (! isset($item['contributions']) || ! is_int($item['contributions']) || $item['contributions'] < 0) {
                throw new CollectorException('invalid_contract', 'Contributor counts must be non-negative integers.', false);
            }
        }

        return $body;
    }

    public function account(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['account_external_id'] ?? null) !== $expected['account_external_id']) {
            throw new CollectorException('identity_mismatch', 'Account identity did not match.', false);
        }
        if (! is_string($body['login'] ?? null) || $body['login'] === '') {
            throw new CollectorException('invalid_contract', 'Account login is missing.', false);
        }

        return $body;
    }

    public function accountRepositories(array $body, array $expected): array
    {
        $this->echoIds($body, $expected);
        if (($body['account_external_id'] ?? null) !== $expected['account_external_id']) {
            throw new CollectorException('identity_mismatch', 'Account repository identity did not match.', false);
        }
        if (! is_array($body['items'] ?? null)) {
            throw new CollectorException('invalid_contract', 'Account repository list is invalid.', false);
        }
        foreach ($body['items'] as $item) {
            $this->repository($item);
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
