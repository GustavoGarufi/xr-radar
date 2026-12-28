<?php

namespace App\Services;

use App\Models\CollectionHeartbeat;

class CollectionHeartbeatRecorder
{
    /**
     * @param  array<string, mixed>  $detail
     */
    public function touch(string $component, array $detail = []): void
    {
        $now = radar_now();
        CollectionHeartbeat::query()->updateOrCreate(
            ['component' => $component],
            [
                'last_seen_at' => $now,
                'detail' => $detail === [] ? null : $detail,
            ],
        );
    }
}
