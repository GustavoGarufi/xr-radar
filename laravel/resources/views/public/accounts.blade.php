@extends('layouts.public')
@section('title', 'XR Radar — Accounts')
@section('content')
    <section class="hero compact">
        <h1>Accounts</h1>
        <p class="lede">Search developers and organizations that already appear on a publicly visible catalog project. Filters stay in the URL.</p>
    </section>

    <div class="surface-head">
        <h2>Filters</h2>
        @include('public.partials.info-tip', [
            'label' => 'About account filters',
            'text' => 'Search matches login, account type, and publicly visible owned project names without regard to letter case. User and organization filters limit the list. Accounts without a public catalog presence stay unpublished.',
        ])
    </div>
    <form class="filters" method="get" action="{{ route('accounts') }}">
        <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Type
            <select name="type">
                <option value="">Any</option>
                <option value="user" @selected(($filters['type'] ?? '') === 'user')>User</option>
                <option value="organization" @selected(($filters['type'] ?? '') === 'organization')>Organization</option>
            </select>
        </label>
        <button type="submit">Apply</button>
    </form>

    @if($accounts->isEmpty())
        <p class="empty">No accounts match these filters. Clear a filter or wait until a visible project stores an owner or contributor account.</p>
    @else
        <div class="surface-head">
            <h2>Developers and organizations</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the account directory',
                'text' => 'Each row is a durable GitHub account ID. A renamed login keeps the same ID. Open an account to see owned repositories, commit contributions, and participation. Follow stays in this browser and does not add operator tracking. /api/v1/accounts uses the same publication policy.',
            ])
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Login</th>
                        <th>Type</th>
                        <th>GitHub ID</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($accounts as $account)
                    <tr>
                        <td><a href="{{ route('account', $account->id) }}">{{ $account->login }}</a></td>
                        <td>{{ $account->account_type ?: '—' }}</td>
                        <td class="tabular">{{ $account->external_id }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $accounts->onEachSide(1)->links('public.pagination') }}
    @endif
@endsection
