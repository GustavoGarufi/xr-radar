<?php

namespace App\Services;

use App\Models\CollectionUnit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CollectorClient
{
    public function post(string $path, array $payload): array
    {
        $token = (string) config('radar.collector_token');
        if ($token === '') {
            throw new RuntimeException('Collector service token is not configured.');
        }

        try {
            $response = Http::baseUrl(rtrim((string) config('radar.collector_url'), '/'))
                ->acceptJson()
                ->asJson()
                ->withToken($token)
                ->connectTimeout((int) config('radar.collector_connect_timeout'))
                ->timeout((int) config('radar.collector_timeout'))
                ->post($path, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Collector request failed', [
                'path' => $path,
                'run_id' => $payload['run_id'] ?? null,
                'unit_id' => $payload['unit_id'] ?? null,
            ]);

            throw new CollectorException('timeout', 'The collector timed out.', true, 20);
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new CollectorException('invalid_contract', 'The collector returned a malformed response.', false);
        }

        if ($response->failed()) {
            $error = $body['error'] ?? [];
            throw new CollectorException(
                (string) ($error['code'] ?? 'upstream_unavailable'),
                (string) ($error['message'] ?? 'The collector request failed.'),
                (bool) ($error['retryable'] ?? false),
                isset($error['retry_after_seconds']) ? (int) $error['retry_after_seconds'] : null,
                $error['quota_reset_at'] ?? null,
                isset($error['quota_resource']) ? (string) $error['quota_resource'] : null,
            );
        }

        return $body;
    }

    public function search(CollectionUnit $unit): array
    {
        return $this->post('/v1/search', $unit->payload);
    }
}
