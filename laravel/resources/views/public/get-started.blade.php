@extends('layouts.public')
@section('title', 'XR Radar — Get started')
@section('content')
    <section class="hero compact">
        <p class="eyebrow">How to use the catalog</p>
        <h1>Get started</h1>
        <p class="lede">XR Radar is a public catalog of XR software. It stores GitHub metadata for accepted public XR repositories, then shows those stored facts on Overview, Directory, Accounts, Contribute, Emerging, project pages, Analytics, Library, and the comparison drawer. This page is the first path through the site. Each table, graph, metric group, and similar surface also has a small ⓘ icon with a local explanation.</p>
    </section>

    <section class="panel">
        <h2>What this catalog is</h2>
        <p>Use XR Radar to find public XR projects, see whether they are moving, and inspect the observations behind the numbers. The catalog is the observed set of accepted public XR repositories. Discovery still has gaps: GitHub search is capped, some repositories lack XR topic tags, and creator or contributor leads still need XR relevance evidence. It is not a complete census of XR software.</p>
        <ul class="get-started-notes">
            <li>Counts come from stored GitHub metadata. XR Radar does not run project code.</li>
            <li>A project can belong to more than one category, topic, or language. Totals count unique projects unless a table says otherwise.</li>
            <li>The public directory shows recognized SPDX licenses only. Missing or unrecognized licenses stay out of that view. Visibility is never used to infer a license.</li>
            <li>Maintenance signals such as recent pushes, stars, forks, and open issues are not a quality score.</li>
            <li>Star, Watch, and creator Follow stay in this browser. Follow is keyed by a durable account ID. They are not GitHub stars, watches, or follows, and they do not need a GitHub login. Contribute bookmarks, tracker status, recommendation preferences, Emerging card or table view, saved searches, and the theme toggle also stay in this browser.</li>
        </ul>
    </section>

    <section class="panel">
        <h2>First path</h2>
        <p>Follow these steps in order the first time you use the catalog. Each step opens a public page. You can return here from the Get started icon in the header.</p>
        <ol class="get-started-steps">
            <li>
                <a href="{{ route('overview') }}">Open Overview</a> for the catalog snapshot.
                <ul>
                    <li>Catalog metrics count visible projects, discoveries in the last 7 days, projects pushed in the last 30 days, and recent releases.</li>
                    <li>New projects to look out for lists the top 5 visible projects created on GitHub in the last 90 days, ranked by stars, then latest push.</li>
                    <li>Emerging projects lists accepted visible projects first seen or created in the last 90 days that are not already on lookout. Separate sections list recent projects from established XR contributors and from operator-tracked creators. Those lists can be empty while coverage is still a sample. <a href="{{ route('emerging') }}">Open Emerging</a> for discovery cards, clickable presets, 7, 30, and 90 day filters, and contribution-impact scores. Missing growth history stays unknown and appears as a dash, not as zero growth. Card or table view stays in this browser.</li>
                    <li>Recent discoveries are the newest projects added to this catalog. First seen is the date XR Radar first stored the repository, which can be later than the GitHub creation date.</li>
                    <li>Seven-day star change ranks positive gains only. Declines stay on the project page. A ranking needs two observations seven UTC days apart, with the latest sample at most 48 hours old. If history is too short, the list stays empty instead of inventing a trend.</li>
                    <li>Categories count a project once in each matching category and once in the overall total. Open a category to filter Directory.</li>
                    <li>Daily discoveries chart the last 30 UTC days. A day with no discoveries stays at zero.</li>
                    <li>Source status shows GitHub refresh coverage and the separate WebXR reference snapshot.</li>
                    <li>The comparison button beside a project name adds that project to the sticky comparison drawer.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('directory') }}">Use Directory</a> to find a project or account.
                <ul>
                    <li>Directory opens Projects, Accounts, or Contribute. Search matches project name, owner, and description without regard to letter case.</li>
                    <li><a href="{{ route('contribute') }}">Open Contribute</a> for a board of stored open issues with contribution label variations. Cards show languages, topics, assignment, and a score footer. Assignment unknown stays unknown. Unassigned does not mean available. Preferences, bookmarks, and tracker status stay in this browser and do not change GitHub.</li>
                    <li>Topic, language, and license filters accept typing. Activity can limit the list to repositories pushed in the last 30 days, or to unknown activity when GitHub reported no push date. Contribution opportunities limits the list to projects with stored open issues labeled good first issue or help wanted.</li>
                    <li>Sort by first seen, name, language, license, latest push, or stars. Filters stay in the URL, so you can copy or reload the same view.</li>
                    <li>Active filters appear as pills. Remove a pill to drop that filter without clearing the rest.</li>
                    <li>Save this search stores the current Directory filters from the URL in this browser. Library restores that search later.</li>
                    <li>The table shows languages, recognized license, stars, forks, last push, and first seen. Never refreshed and stale labels appear when metadata freshness needs attention. Missing star or fork counts stay blank.</li>
                </ul>
            </li>
            <li>
                Open a project to inspect the stored record.
                <ul>
                    <li>The shared header and primary metrics stay visible. Overview, Issues, Pull requests, and Health are content tabs. The selected tab is marked, and each tab has its own URL so back and forward keep working.</li>
                    <li>Overview shows languages, history, contributors, related projects, releases, and general project information.</li>
                    <li>Issues lists stored issues, bugs, contribution opportunities, and filters. Pull requests are never stored as issues.</li>
                    <li>Pull requests lists stored pull request activity, authors, sampled reviewers, and merges.</li>
                    <li>Health lists maintenance signals, community files, and documented compatibility. Absence of a compatibility fact means not documented here, not incompatible.</li>
                    <li>Project metrics show stars, forks, license, archive state, collected open issues, collected open bugs, and a difficulty hint. Difficulty is not a quality score.</li>
                    <li>The comparison button beside the project name adds the project to the drawer without leaving the page.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('accounts') }}">Use Accounts</a> to find a developer, organization, or automation account, or open an account page from a project owner or contributor link.
                <ul>
                    <li>Search matches login, account type, and publicly visible owned project names without regard to letter case. The directory defaults to ordinary accounts. GitHub User is not treated as proof of a personal identity. Organizations, bots, AI agents, unknown identities, and participation tags stay available through filters. Tags can be combined, and filters stay in the URL.</li>
                    <li>Default columns show avatar and username, tags, observed commits, projects contributed to, merged pull requests, and last activity where space permits. Optional columns keep every other stored metric reachable. Sort and pagination run on the server across the filtered catalog.</li>
                    <li>Observed commits and projects contributed to are different figures. Missing coverage stays blank. Sampled or capped history is labeled. Uncollected activity is not treated as inactivity.</li>
                    <li>Participation tags describe stored roles such as project owner, core contributor, reviewer, or automation. Recently observed means the first stored participation evidence is recent. It does not mean the person is a new developer. Tags are not a quality ranking.</li>
                    <li>The account page lists identity classification, owned repositories, commit contributions, participation counters, and a Developer network graph with a table alternative. GitHub User is not treated as proof of a personal identity. Graph edges are stored ecosystem relationships, not friendships. Relationship filters recalculate stored evidence and do not collect from GitHub.</li>
                    <li>A renamed login keeps the same account ID. Follow stores that account ID in this browser.</li>
                </ul>
            </li>
            <li>
                Use Star or Watch on Overview lookout rows or on a project page to keep a local shortlist in this browser.
                <ul>
                    <li>Star marks a project you want to remember.</li>
                    <li>Watch marks a project you want to keep an eye on.</li>
                    <li>Follow marks a creator or organization account you want to remember.</li>
                    <li>Those actions stay in this browser’s storage. Clearing site data removes the shortlist. Clearing site data deletes the local library. They do not change GitHub, and they are not shared with other browsers or devices.</li>
                    <li><a href="{{ route('library') }}">Open Library</a> to see starred projects, watched projects, followed accounts, saved searches, and the local feed from this browser.</li>
                    <li>The Feed tab lists stored catalog events from this browser’s watches and follows over the last 30 days. Hidden projects disappear. The feed does not call GitHub. The older <a href="{{ route('feed') }}">/feed</a> address opens the same Library tab.</li>
                </ul>
            </li>
            <li>
                <a href="{{ route('aggregations') }}">Open Analytics</a> for catalog-wide summaries of the public list.
                <ul>
                    <li>Coverage counts visible projects, projects with a stored language byte list, languages observed, and licenses observed.</li>
                    <li>Most-used languages count a project once for each language GitHub reported for it. Stars and forks are summed across those projects.</li>
                    <li>Most common licenses count a project once for its recognized SPDX license.</li>
                    <li>Most-starred projects lists the ten most-starred public projects with languages, license, stars, and forks.</li>
                    <li>Language and license pairs count how often a language appears with a recognized license. A project can contribute to more than one pair.</li>
                    <li>Until a language byte list is collected, language tables fall back to the stored primary language.</li>
                    <li>Language and category trend charts keep four separate series: absolute growth, proportional share, newly created cohort, and activity inside a consistent historical cohort. Missing days stay gaps. The charts describe the observed catalog.</li>
                    <li>Fork rankings list most-forked projects, fork growth when history covers the window, fork-to-star ratio, active derivatives, unique contributors, external pull request participation, and contributor friendliness. Missing coverage stays unknown. These lists are not a quality score.</li>
                </ul>
            </li>
            <li>
                Compare projects with the sticky drawer, or open the <a href="{{ route('compare') }}">compare fallback</a> with catalog IDs.
                <ul>
                    <li>Use the comparison button beside a project name. You can select up to four projects. A fifth selection is refused with a message.</li>
                    <li>Search in the drawer by project name, full repository name, or catalog ID. Autocomplete shows project names and owners.</li>
                    <li>The collapsed footer shows the selected projects and count. Open it to compare stored facts without leaving the page. Escape closes the panel.</li>
                    <li>The selection stays in this tab during internal navigation and clears on a browser refresh.</li>
                    <li>Missing metrics stay blank. Hidden, private, unrecognized-license, and unknown IDs are refused.</li>
                    <li>Language badges open the directory language filter. Stored owners and contributors link to account profiles. The top five stored contributors appear with a View all link to the project contributor list. Missing contributor coverage stays labeled.</li>
                    <li>Documented compatibility and stored health signals appear in the shared comparison table. These signals are not a quality score.</li>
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
