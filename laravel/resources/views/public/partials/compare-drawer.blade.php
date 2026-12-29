<div class="compare-drawer" data-compare-drawer hidden>
    <div class="compare-drawer-bar">
        <button type="button" class="compare-drawer-toggle" data-compare-expand aria-expanded="false" aria-controls="compare-drawer-panel">
            <span data-compare-count>0 selected</span>
            <span class="compare-drawer-names" data-compare-names>No projects selected</span>
        </button>
        <button type="button" class="compare-drawer-clear" data-compare-clear>Clear all</button>
    </div>
    <div class="compare-drawer-panel" id="compare-drawer-panel" data-compare-panel hidden>
        <div class="surface-head">
            <h2 class="compare-drawer-title">
                @include('public.partials.lucide-icon', ['name' => 'arrow-left-right'])
                Compare projects
            </h2>
            @include('public.partials.info-tip', [
                'label' => 'About the comparison drawer',
                'text' => 'Select up to four publicly visible projects from any public page. Search by project name, full repository name, or catalog ID. Comparison uses stored catalog facts and makes no GitHub request. Language badges open the directory language filter. Stored owners and contributors link to account profiles. Missing contributor coverage stays labeled. The selection stays in this tab during internal navigation and clears on a browser refresh. /compare remains a deep-link fallback.',
            ])
        </div>
        <p class="hint" data-compare-feedback role="status"></p>
        <div class="compare-selected" data-compare-selected></div>
        <label class="compare-search">Search projects
            <input type="search" data-compare-search maxlength="100" autocomplete="off" aria-autocomplete="list" aria-controls="compare-search-list" aria-expanded="false">
        </label>
        <ul class="combo-list" id="compare-search-list" data-compare-suggest hidden role="listbox"></ul>
        <div class="compare-drawer-actions">
            <button type="button" data-compare-run>Compare selected</button>
            <a data-compare-deeplink href="{{ route('compare') }}">Open compare page</a>
            <button type="button" data-compare-close>Close</button>
        </div>
        <div class="table-wrap" data-compare-results hidden></div>
    </div>
</div>
