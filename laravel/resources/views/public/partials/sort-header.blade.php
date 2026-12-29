@php
    $column = $column ?? '';
    $label = $label ?? '';
    $routeName = $routeName ?? 'directory';
    $defaultSort = $defaultSort ?? 'first_seen';
    $textColumns = $textColumns ?? ['name', 'language', 'license', 'login', 'kind'];
    $optionalCol = $optionalCol ?? null;
    $extraClass = $extraClass ?? null;
    $firstDir = in_array($column, $textColumns, true) ? 'asc' : 'desc';
    $currentSort = $filters['sort'] ?? $defaultSort;
    $currentDir = $filters['dir'] ?? (in_array($currentSort, $textColumns, true) ? 'asc' : 'desc');
    $isDefault = empty($filters['sort']) && empty($filters['dir']);
    $isActive = ! $isDefault && $currentSort === $column;
    $query = collect($filters)->except(['page'])->filter(fn ($value) => $value !== null && $value !== '')->all();

    if (! $isActive) {
        $next = array_merge($query, ['sort' => $column, 'dir' => $firstDir]);
        $aria = 'none';
        $indicator = '';
    } elseif ($currentDir === $firstDir) {
        $next = array_merge($query, ['sort' => $column, 'dir' => $firstDir === 'asc' ? 'desc' : 'asc']);
        $aria = $currentDir === 'asc' ? 'ascending' : 'descending';
        $indicator = $currentDir === 'asc' ? '↑' : '↓';
    } else {
        $next = collect($query)->except(['sort', 'dir'])->all();
        $aria = $currentDir === 'asc' ? 'ascending' : 'descending';
        $indicator = $currentDir === 'asc' ? '↑' : '↓';
    }
@endphp
<th aria-sort="{{ $aria }}" @if($optionalCol) data-optional-col="{{ $optionalCol }}" @endif @if($extraClass) class="{{ $extraClass }}" @endif>
    <a class="sort-header" href="{{ route($routeName, $next) }}">
        <span>{{ $label }}</span>
        @if($indicator !== '')
            <span class="sort-indicator" aria-hidden="true">{{ $indicator }}</span>
        @endif
    </a>
</th>
