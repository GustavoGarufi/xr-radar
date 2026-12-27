<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        <x-filament::section>
            <x-slot name="heading">Projects needing review</x-slot>
            <p class="text-2xl font-semibold">{{ $this->getReviewCount() }}</p>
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
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th>Job</th>
                        <th>Status</th>
                        <th>Discovered</th>
                        <th>Updated</th>
                        <th>Rejected</th>
                        <th>Started</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($this->getLatestRuns() as $run)
                        <tr>
                            <td>{{ $run->job }}</td>
                            <td>{{ $run->status }}</td>
                            <td>{{ $run->projects_discovered }}</td>
                            <td>{{ $run->projects_updated }}</td>
                            <td>{{ $run->rejected_rows }}</td>
                            <td>{{ $run->started_at?->utc()->toIso8601String() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
