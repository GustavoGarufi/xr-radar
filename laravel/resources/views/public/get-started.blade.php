@extends('layouts.public')
@section('title', 'XR Radar — Get started')
@section('content')
    <section class="hero compact">
        <p class="eyebrow">How to use the catalog</p>
        <h1>Get started</h1>
        <p class="lede">XR Radar is a public catalog of XR software. It stores GitHub metadata for accepted public XR repositories, then shows those stored facts on Overview, Directory, Accounts, Emerging, project pages, Aggregations, Compare, Library, and Feed. This page is the first path through the site. Each table, graph, metric group, and similar surface also has a small ⓘ icon with a local explanation.</p>
    </section>

    <section class="panel">
        <h2>What this catalog is</h2>
        <p>Use XR Radar to find public XR projects, see whether they are moving, and inspect the observations behind the numbers. The catalog is the observed set of accepted public XR repositories. Discovery still has gaps: GitHub search is capped, some repositories lack XR topic tags, and creator or contributor leads still need XR relevance evidence. It is not a complete census of XR software.</p>
        <ul class="get-started-notes">
            <li>Counts come from stored GitHub metadata. XR Radar does not run project code.</li>
            <li>A project can belong to more than one category, topic, or language. Totals count unique projects unless a table says otherwise.</li>
            <li>The public directory shows recognized SPDX licenses only. Missing or unrecognized licenses stay out of that view. Visibility is never used to infer a license.</li>
            <li>Maintenance signals such as recent pushes, stars, forks, and open issues are not a quality score.</li>
            <li>Star, Watch, and creator Follow stay in this browser. Follow is keyed by a durable account ID. They are not GitHub stars, watches, or follows, and they do not need a GitHub login.</li>
        </ul>
    </section>

    <section class="panel">
        <h2>First path</h2>
        <p>Follow these steps in order the first time you use the catalog. Each step opens a public page. You can return here from the Get started tab after Feed.</p>
        <ol class="get-started-steps">
            <li>
                <a href="{{ route('overview') }}">Open Overview</a> for the catalog snapshot.
                <ul>
                    <li>Catalog metrics count visible projects, discoveries in the last 7 days, projects pushed in the last 30 days, and recent releases.</li>
                    <li>New projects to look out for lists the top 5 visible projects created on GitHub in the last 90 days, ranked by stars, then latest push.</li>
                    <li>Emerging projects lists accepted visible projects first seen or created in the last 90 days that are not already on lookout. Separate sections list recent projects from established XR contributors and from operator-tracked creators. Those lists can be empty while coverage is still a sample. <a href="{{ route('emerging') }}">Open Emerging</a> for the same lists.</li>
                    <li>Recent discoveries are the newest projects added to this catalog. First seen is the date XR Radar first stored the repository, which can be later than the GitHub creation date.</li>
                    <li>Seven-day star change ranks positive gains only. Declines stay on the project page. A ranking needs two observations seven UTC days apart, with the latest sample at most 48 hours old. If history is too short, the list stays empty instead of inventing a trend.</li>
                    <li>Categories count a project once in each matching category and once in the overall total. Open a category to filter Directory.</li>
                    <li>Daily discoveries chart the last 30 UTC days. A day with no discoveries stays at zero.</li>
                    <li>Source status shows GitHub refresh coverage and the separate WebXR reference snapshot.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('directory') }}">Use Directory</a> to find a project.
                <ul>
                    <li>Search matches project name, owner, and description without regard to letter case.</li>
                    <li>Topic, language, and license filters accept typing. Activity can limit the list to repositories pushed in the last 30 days, or to unknown activity when GitHub reported no push date. Contribution opportunities limits the list to projects with stored open issues labeled good first issue or help wanted.</li>
                    <li>Sort by first seen, name, language, license, latest push, or stars. Filters stay in the URL, so you can copy or reload the same view.</li>
                    <li>Active filters appear as pills. Remove a pill to drop that filter without clearing the rest.</li>
                    <li>Save this search stores the current Directory filters from the URL in this browser. Library restores that search later.</li>
                    <li>The table shows languages, recognized license, stars, last push, and first seen. Never refreshed and stale labels appear when metadata freshness needs attention. Missing star counts stay blank.</li>
                </ul>
            </li>
            <li>
                Open a project to inspect the stored record.
                <ul>
                    <li>Project metrics show stars, forks, license, archive state, collected open issues, collected open bugs, and a difficulty hint. Difficulty uses open issues, stars, and whether the repository was pushed in the last 30 days. It is not a quality score.</li>
                    <li>Signals list first seen, GitHub created, last push, last observation, last successful refresh, metadata freshness, and the separate release, language, issue, contributor, issue-history, pull-request, community, and compatibility check times. A completed metadata refresh does not mark those other domains fresh.</li>
                    <li>Language mix uses stored GitHub language byte counts. Percentages are not estimated. Share change compares with an earlier snapshot when one exists. Missing history stays blank.</li>
                    <li>Stars and forks plot stored observations for 7, 30, 90, or 365 days. Gaps stay visible and are not filled. The observation table lists the same history, with missing values shown as gap.</li>
                    <li>Observed releases list published releases seen on the first GitHub page. Drafts are excluded. An empty list means no published release has been observed yet.</li>
                    <li>The owner account links to a public account page when a durable GitHub account ID is stored. Original creator stays unknown unless it can be established. The maintainer list shows the owner and commit contributors only.</li>
                    <li>Contributor lists disclose GitHub’s cache delay and any anonymous remainder. Empty or unavailable lists stay empty with a coverage reason. Incomplete contributor coverage stays marked. Commit counts are not a quality score.</li>
                    <li>Issue and pull request tabs list stored GitHub history. Pull requests are never stored as issues. Coverage and the last since cursor are shown. A capped sync stays incomplete. Review sampling is incomplete by design.</li>
                    <li>Contribution opportunities are open issues with published GitHub labels such as good first issue or help wanted.</li>
                    <li>The health tab lists archive state, push recency, community files, issue age, and responsiveness separately. Difficulty remains one labeled input. Responsiveness stays unknown until issues are collected.</li>
                    <li>Related through shared owners lists other visible projects with the same owner account. Related through shared contributors lists visible projects that share a stored commit contributor. Those relationships are labeled separately. Incomplete contributor coverage is marked. Hidden, private, and unrecognized-license projects never appear.</li>
                    <li>Documented compatibility lists engines, runtimes, devices, or platforms named in stored README or manifest text. Each fact cites a stored source path. Absence means not documented here, not incompatible. XR Radar does not execute repository code.</li>
                    <li>Open on GitHub goes to the source repository. XR Radar does not replace the GitHub page.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('accounts') }}">Use Accounts</a> to find a developer or organization, or open an account page from a project owner or contributor link.
                <ul>
                    <li>Search matches login, account type, and publicly visible owned project names without regard to letter case. Filter to users or organizations.</li>
                    <li>The account page lists publicly visible owned repositories, stored commit contributions, and participation counters from stored roles. Missing coverage stays blank. These are not a quality ranking.</li>
                    <li>A renamed login keeps the same account ID. The same owner on two catalog repositories is one account.</li>
                    <li>The repository graph is a table of owned repositories and commit contributions. Shared owners and commit contributors stay labeled separately. It is not a follower graph.</li>
                    <li>Follow stores that account ID in this browser. Follow is unavailable until an account ID exists.</li>
                </ul>
            </li>
            <li>
                Use Star or Watch on Overview lookout rows or on a project page to keep a local shortlist in this browser.
                <ul>
                    <li>Star marks a project you want to remember.</li>
                    <li>Watch marks a project you want to keep an eye on.</li>
                    <li>Follow marks a creator or organization account you want to remember.</li>
                    <li>Those actions stay in this browser’s storage. Clearing site data removes the shortlist. Clearing site data deletes the local library. They do not change GitHub, and they are not shared with other browsers or devices.</li>
                    <li><a href="{{ route('library') }}">Open Library</a> to see starred projects, watched projects, followed creators, and saved searches from this browser.</li>
                    <li><a href="{{ route('feed') }}">Open Feed</a> for stored catalog events from this browser’s watches and follows over the last 30 days. Hidden projects disappear. The feed does not call GitHub.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('aggregations') }}">Open Aggregations</a> for catalog-wide summaries of the public list.
                <ul>
                    <li>Coverage counts visible projects, projects with a stored language byte list, languages observed, and licenses observed.</li>
                    <li>Most-used languages count a project once for each language GitHub reported for it. Stars and forks are summed across those projects.</li>
                    <li>Most common licenses count a project once for its recognized SPDX license.</li>
                    <li>Most-starred projects lists the ten most-starred public projects with languages, license, stars, and forks.</li>
                    <li>Language and license pairs count how often a language appears with a recognized license. A project can contribute to more than one pair.</li>
                    <li>Until a language byte list is collected, language tables fall back to the stored primary language.</li>
                    <li>Language and category trend charts keep four separate series: absolute growth, proportional share, newly created cohort, and activity inside a consistent historical cohort. Missing days stay gaps. The charts describe the observed catalog.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('compare') }}">Compare projects</a> with stored facts.
                <ul>
                    <li>Enter up to four catalog project IDs. Comparison uses stored facts only and makes no GitHub request.</li>
                    <li>Missing metrics stay blank. Hidden, private, unrecognized-license, and unknown IDs are refused.</li>
                    <li>Documented compatibility appears beside the other stored facts. Each fact cites a source path. Absence means not documented here, not incompatible.</li>
                    <li>Stored health signals appear as separate rows: community file share, responsiveness, median close time, median open issue age, and coverage. Missing values stay blank. These signals are not a quality score.</li>
                </ul>
            </li>
        </ol>
    </section>

    <section class="panel">
        <h2>How to read the numbers</h2>
        <ul class="get-started-notes">
            <li>The catalog is the observed set of accepted public XR repositories, not a complete XR census. Remaining discovery gaps include GitHub’s 1,000-result search cap and repositories that never matched a configured query. Creator and contributor discovery still require XR relevance evidence. A follow, an operator track, or a prior contribution is a lead, not automatic catalog membership. Tracking a creator does not import every repository they own.</li>
            <li>Contributor statistics can be a few hours old. Anonymous authors stay separate from identified accounts. Missing contributor lists stay empty with a coverage reason.</li>
            <li>Missing values stay blank, show as a dash, or appear as a gap. They are not filled in as zero.</li>
            <li>Metadata is fresh only after a successful repository refresh inside the {{ config('radar.freshness_hours') }}-hour window. Discovery observations do not count as refreshes. Never refreshed is reported separately from stale.</li>
            <li>Release, language, issue-count, contributor, issue-history, pull-request, community, and compatibility freshness use their own success timestamps. A project can be fresh for metadata and still waiting on those other domains. Incomplete or sampled coverage stays labeled. Missing counts stay blank rather than zero.</li>
            <li>Collected open issues exclude pull requests. Open bugs are open issues labeled <code>bug</code>. GitHub’s repository open-issue count includes pull requests and is a different stored figure. Issue counts stay blank until collection succeeds.</li>
            <li>Issue and pull request history use GitHub list endpoints. Search stays a cheap sampled count. Opportunity labels come from GitHub. Participation counters come from stored roles.</li>
            <li>Seven-day rankings and project charts need real observation days. Missing days stay gaps. XR Radar does not invent history to fill a chart.</li>
            <li>Look for the ⓘ icon beside a table, graph, metric group, or list when you need the rule behind that surface. The icon opens on hover, keyboard focus, or tap, and closes with Escape.</li>
            <li>The moon or sun button in the header switches light and dark mode for this browser.</li>
        </ul>
    </section>
@endsection
