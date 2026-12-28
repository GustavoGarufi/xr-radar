<?php

namespace App\Services;

use App\Models\Category;
use App\Models\DiscoverySetting;
use App\Models\Topic;

class CatalogSeeder
{
    public function seed(): void
    {
        $order = 0;
        foreach (config('radar.default_categories') as $slug => $category) {
            $model = Category::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $category['name'], 'sort_order' => $order++],
            );
            $topicIds = [];
            foreach ($category['topics'] as $topicSlug) {
                $topic = Topic::query()->firstOrCreate(['slug' => $topicSlug], ['enabled' => true]);
                $topicIds[] = $topic->id;
            }
            $model->topics()->syncWithoutDetaching($topicIds);
        }

        if (! DiscoverySetting::query()->where('active', true)->exists()) {
            DiscoverySetting::query()->create([
                'revision' => 1,
                'active' => true,
                'payload' => [
                    'modes' => ['new', 'active', 'popular'],
                    'created_within_days' => 14,
                    'pushed_within_days' => 30,
                    'per_page' => 10,
                    'max_pages' => 2,
                    'refresh_limit' => 100,
                    'release_limit' => 100,
                    'enabled' => true,
                    'schedule' => 'daily',
                ],
            ]);
        }

        app(DomainSchedule::class)->ensure();
    }
}
