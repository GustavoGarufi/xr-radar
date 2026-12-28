<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        <x-filament::section>
            <x-slot name="heading">Projects needing review</x-slot>
            <p class="text-2xl font-semibold">{{ $this->getReviewCount() }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Metadata freshness</x-slot>
            @php($freshness = $this->getMetadataFreshness())
            <p>Window: {{ $freshness['freshness_hours'] }} hours</p>
            <p>Fresh: {{ $freshness['fresh_projects'] }}</p>
            <p>Stale: {{ $freshness['stale_projects'] }}</p>
            <p>Never refreshed: {{ $freshness['never_refreshed_projects'] }}</p>
            <p>Last successful refresh: {{ $freshness['last_successful_acquisition'] ?: 'none yet' }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">WebXR freshness</x-slot>
            @php($webxr = $this->getWebxr())
            <p>Last success: {{ $webxr?->acquired_at?->utc()->toIso8601String() ?? 'never' }}</p>
            <p>Last attempt: {{ $webxr?->last_attempt_at?->utc()->toIso8601String() ?? 'never' }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Quota cooldowns</x-slot>
            @forelse($this->getCooldowns() as $cooldown)
                <p>{{ $cooldown->resource }} until {{ $cooldown->cool_until->utc()->toIso8601String() }}</p>
            @empty
                <p>No active cooldown records.</p>
            @endforelse
        </x-filament::section>
    </div>

    <x-filament::section class="mt-6">
        <x-slot name="heading">Recent runs</x-slot>
        {{ $this->getTable() }}
    </x-filament::section>
</x-filament-panels::page>
