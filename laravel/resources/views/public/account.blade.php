@extends('layouts.public')
@section('title', $account->login.' — XR Radar')
@section('content')
    <p class="eyebrow"><a href="{{ route('directory') }}">Directory</a></p>
    <section class="hero compact">
        <h1>{{ $account->login }}</h1>
        <p class="lede">{{ $account->account_type ?: 'GitHub account' }} · durable ID {{ $account->external_id }}</p>
        @if($account->html_url)
            <p><a href="{{ $account->html_url }}" rel="noreferrer">Open on GitHub</a></p>
        @endif
        @include('public.partials.follow-account', ['account' => $account])
        <p class="hint">Follow is stored in this browser and keyed by this account ID. GitHub login is not required.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Owned repositories</h2>
            @include('public.partials.info-tip', [
                'label' => 'About owned repositories',
                'text' => 'These are publicly visible catalog repositories whose current owner is this account. A rename keeps the same account ID. Hidden, private, and unrecognized-license projects stay unpublished. Original creator stays unknown unless it can be established from public data.',
            ])
        </div>
        <ul class="release-list">
            @forelse($owned as $project)
                <li>
                    <a href="{{ route('project', $project->id) }}">{{ $project->full_name }}</a>
                    <span>{{ $project->description }}</span>
                </li>
            @empty
                <li class="empty">No publicly visible owned repositories are stored for this account.</li>
            @endforelse
        </ul>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Commit contributions</h2>
            @include('public.partials.info-tip', [
                'label' => 'About commit contributions',
                'text' => 'This thin maintainer view lists commit contributions on publicly visible catalog projects. GitHub contributor statistics can be a few hours old. Counts are participation signals, not a quality score. /api/v1/accounts/{id} returns the same visible projects.',
            ])
        </div>
        <p class="hint">{{ $maintainers_note }} GitHub contributor statistics can be a few hours old.</p>
        <div class="table-wrap">
        <table class="sortable-table">
            <caption>Latest stored commit contributions</caption>
            <thead><tr>
                <th data-sort-type="text">Project</th>
                <th data-sort-type="number">Commits</th>
                <th data-sort-type="date">Observed</th>
            </tr></thead>
            <tbody>
            @forelse($contributed as $row)
                <tr>
                    <td><a href="{{ route('project', $row->project_id) }}">{{ $row->project?->full_name }}</a></td>
                    <td class="tabular" data-sort-value="{{ $row->contributions }}">{{ $row->contributions }}</td>
                    <td data-sort-value="{{ $row->observed_on->toDateString() }}">{{ radar_date($row->observed_on) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No publicly visible commit contributions are stored for this account.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Repository graph</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the repository graph',
                'text' => 'This table lists publicly visible owned repositories and stored commit contributions. Shared owners and commit contributors stay labeled separately. Hidden, private, and unrecognized-license projects never appear. It is not a follower graph. /api/v1/accounts/{id}/repositories returns the same rows.',
            ])
        </div>
        <p class="hint">{{ $repositoryGraph['sample_note'] }}</p>
        <div class="table-wrap">
        <table class="sortable-table">
            <caption>Owned repositories and commit contributions</caption>
            <thead><tr>
                <th data-sort-type="text">Project</th>
                <th data-sort-type="text">Relationship</th>
                <th data-sort-type="number">Commits</th>
            </tr></thead>
            <tbody>
            @forelse($repositoryGraph['repositories'] as $row)
                <tr>
                    <td><a href="{{ route('project', $row['project_id']) }}">{{ $row['full_name'] }}</a></td>
                    <td>{{ $row['role_label'] }}</td>
                    <td class="tabular" data-sort-value="{{ $row['contributions'] ?? '' }}">{{ $row['contributions'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No publicly visible repositories are stored for this account.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        {{ $repositoryGraph['repositories']->onEachSide(1)->links('public.pagination') }}
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Participation</h2>
            @include('public.partials.info-tip', [
                'label' => 'About participation',
                'text' => 'These counters come from stored roles: ownership, commit contributions, issue reports, issue closes, pull request authorship, sampled reviews, and merges. Missing coverage stays blank rather than zero. This is not a quality ranking. /api/v1/accounts/{id}/participation returns the same counters.',
            ])
        </div>
        <p class="hint">{{ $participation['coverage_note'] }}</p>
        @if(!empty($participation['partial_coverage']))
            <p class="hint">Partial coverage: blank counters mean this account’s repositories have not been collected for that signal. A stored zero appears only after coverage exists.</p>
        @endif
        <dl class="facts">
            <div><dt>Owned repositories</dt><dd>{{ $participation['owned_repositories'] ?? '—' }}</dd></div>
            <div><dt>Commit contributions</dt><dd>{{ $participation['commit_contributions'] ?? '—' }}</dd></div>
            <div><dt>Issues reported</dt><dd>{{ $participation['issues_reported'] ?? '—' }}</dd></div>
            <div><dt>Issues closed</dt><dd>{{ $participation['issues_closed'] ?? '—' }}</dd></div>
            <div><dt>Pull requests opened</dt><dd>{{ $participation['pull_requests_opened'] ?? '—' }}</dd></div>
            <div><dt>Reviews submitted</dt><dd>{{ $participation['reviews_submitted'] ?? '—' }}</dd></div>
            <div><dt>Pull requests merged</dt><dd>{{ $participation['pull_requests_merged'] ?? '—' }}</dd></div>
        </dl>
    </section>
@endsection
