<x-filament-panels::page>
    @php($report = $this->getReport())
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
        <x-filament::section>
            <x-slot name="heading">Discovered totals</x-slot>
            <p>Catalog projects: {{ $report['discovered_total'] }}</p>
            <p>Publicly visible: {{ $report['visible_total'] }}</p>
            <p>Accepted candidates: {{ $report['candidates_accepted'] }}</p>
            <p>Rejected candidates: {{ $report['candidates_rejected'] }}</p>
            <p>Pending candidates: {{ $report['candidates_pending'] }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Discovery rate and throughput</x-slot>
            <p>Projects discovered in 24 hours: {{ $report['discovery_rate_24h'] }}</p>
            <p>Candidates accepted in 24 hours: {{ $report['candidates_accepted_24h'] }}</p>
            <p>Units succeeded in 1 hour: {{ $report['throughput_units_1h'] }}</p>
            <p>Units succeeded in 24 hours: {{ $report['throughput_units_24h'] }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">API consumption</x-slot>
            <p>Core budget: {{ $report['api_consumption']['core']['budget'] }} per run</p>
            <p>Core used in 24 hours: {{ $report['api_consumption']['core']['used_24h'] }}</p>
            <p>Core used total: {{ $report['api_consumption']['core']['used_total'] }}</p>
            <p>Search budget: {{ $report['api_consumption']['search']['budget'] }} per run</p>
            <p>Search used in 24 hours: {{ $report['api_consumption']['search']['used_24h'] }}</p>
            <p>Search used total: {{ $report['api_consumption']['search']['used_total'] }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Pending jobs and backlog</x-slot>
            <p>Pending jobs: {{ $report['pending_jobs'] }}</p>
            <p>Pending units: {{ $report['pending_units'] }}</p>
            <p>Queued jobs: {{ $report['queued_jobs'] }}</p>
            <p>Running runs: {{ $report['running_runs'] }}</p>
            <p>Estimated backlog: {{ $report['estimated_backlog']['total'] }}</p>
            <p>Discovery backlog: {{ $report['estimated_backlog']['discovery'] }}</p>
            <p>Metadata backlog: {{ $report['estimated_backlog']['metadata'] }}</p>
            <p>Releases backlog: {{ $report['estimated_backlog']['releases'] }}</p>
            <p>Languages backlog: {{ $report['estimated_backlog']['languages'] }}</p>
            <p>Issues backlog: {{ $report['estimated_backlog']['issues'] }}</p>
            <p>Issue history backlog: {{ $report['estimated_backlog']['issue_history'] }}</p>
            <p>Pull request backlog: {{ $report['estimated_backlog']['pulls'] }}</p>
            <p>Community backlog: {{ $report['estimated_backlog']['community'] }}</p>
            <p>Compatibility backlog: {{ $report['estimated_backlog']['compatibility'] }}</p>
            <p>Contributor backlog: {{ $report['estimated_backlog']['contributors'] }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Historical coverage</x-slot>
            <p>Observation rows: {{ $report['historical_coverage']['observation_rows'] }}</p>
            <p>Observation days: {{ $report['historical_coverage']['observation_days'] }}</p>
            <p>Projects with history: {{ $report['historical_coverage']['projects_with_history'] }}</p>
            <p>First observation day: {{ $report['historical_coverage']['history_start'] ?: 'none yet' }}</p>
            <p>Latest observation day: {{ $report['historical_coverage']['history_end'] ?: 'none yet' }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Failed and partial runs</x-slot>
            <p>Failed runs: {{ $report['failed_runs'] }}</p>
            <p>Partial runs: {{ $report['partial_runs'] }}</p>
            <p>Failed in 24 hours: {{ $report['failed_runs_24h'] }}</p>
            <p>Partial in 24 hours: {{ $report['partial_runs_24h'] }}</p>
            <p>Failed queue jobs: {{ $report['failed_jobs'] }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Scheduler and worker health</x-slot>
            <p>Scheduler: {{ $report['health']['scheduler']['status'] }}</p>
            <p>Scheduler last seen: {{ $report['health']['scheduler']['last_seen_at'] ?: 'never' }}</p>
            <p>Worker: {{ $report['health']['worker']['status'] }}</p>
            <p>Worker last seen: {{ $report['health']['worker']['last_seen_at'] ?: 'never' }}</p>
            <p>Paused domains: {{ $this->pausedDomainCount() }}</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Current limits</x-slot>
            <p>Refresh: {{ $report['limits']['refresh'] }}</p>
            <p>Releases: {{ $report['limits']['releases'] }}</p>
            <p>Languages: {{ $report['limits']['languages'] }}</p>
            <p>Issues: {{ $report['limits']['issues'] }}</p>
            <p>Issue history: {{ $report['limits']['issue_history'] }}</p>
            <p>Pull requests: {{ $report['limits']['pulls'] }}</p>
            <p>Community: {{ $report['limits']['community'] }}</p>
            <p>Compatibility: {{ $report['limits']['compatibility'] }}</p>
            <p>Contributors: {{ $report['limits']['contributors'] }}</p>
        </x-filament::section>
    </div>

    <x-filament::section class="mt-6">
        <x-slot name="heading">Freshness by domain</x-slot>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach($report['freshness_by_domain'] as $domain => $row)
                <div>
                    <p class="font-semibold">{{ ucfirst($domain) }}{{ $row['paused'] ? ' (paused)' : '' }}</p>
                    <p>Interval: {{ $row['interval_minutes'] }} minutes</p>
                    <p>Last status: {{ $row['last_status'] ?: 'none yet' }}</p>
                    <p>Last success: {{ $row['last_success_at'] ?: 'never' }}</p>
                    <p>Next due: {{ $row['next_due_at'] ?: 'due now' }}</p>
                    @if($row['fresh'] !== null)
                        <p>Fresh: {{ $row['fresh'] }} · Stale: {{ $row['stale'] }} · Never: {{ $row['never'] }}@if(array_key_exists('incomplete', $row) && $row['incomplete'] !== null) · Incomplete: {{ $row['incomplete'] }}@endif</p>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section class="mt-6">
        <x-slot name="heading">Recent runs</x-slot>
        {{ $this->getTable() }}
    </x-filament::section>
</x-filament-panels::page>
