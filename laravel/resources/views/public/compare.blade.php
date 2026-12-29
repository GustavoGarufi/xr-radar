@extends('layouts.public')
@section('title', 'XR Radar — Compare')
@section('content')
    <section class="hero compact">
        <h1>Compare</h1>
        <p class="lede">Compare up to {{ $limit }} publicly visible projects using stored catalog facts. Missing metrics stay blank. Unpublished IDs are refused. The comparison drawer on other public pages is the usual way to build this selection. This page remains a deep-link fallback.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Project IDs</h2>
            @include('public.partials.info-tip', [
                'label' => 'About compare IDs',
                'text' => 'Enter up to '.$limit.' catalog project IDs. Comparison uses stored facts only and makes no GitHub request. Hidden, private, unrecognized-license, and unknown IDs are refused with the same publication policy as project pages. /api/v1/compare returns the same stored facts.',
            ])
        </div>
        <form class="filters" method="get" action="{{ route('compare') }}">
            <label>IDs <input type="text" name="ids" value="{{ request('ids') }}" placeholder="12,34,56" maxlength="80"></label>
            <button type="submit">Compare</button>
        </form>
        <p class="hint">Use catalog IDs from project pages. At most {{ $limit }} visible projects can be compared at once.</p>
    </section>

    @if($projects->isNotEmpty())
        <section class="panel">
            <div class="surface-head">
                <h2>Stored facts</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About compared facts',
                    'text' => 'Each column is one visible project. Stars, forks, license, languages, last push, archive state, collected issue counts, owner, stored contributors, latest observed release, documented compatibility, and stored health signals come from catalog facts. Language badges open the directory language filter. Stored owners and contributors link to account profiles. Missing contributor coverage stays labeled. Compatibility facts cite a stored source path. Absence means not documented here, not incompatible. Missing metrics stay blank and are not filled as zero. Health signals are not a quality score.',
                ])
            </div>
            <p class="hint">{{ $sample_note ?? 'Comparison uses stored catalog facts only. Missing metrics stay blank.' }}</p>
            @include('public.partials.compare-facts')
        </section>
    @endif
@endsection
