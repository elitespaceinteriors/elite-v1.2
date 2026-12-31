@php
    $current = $paginator->currentPage();
    $last = max(1, $paginator->lastPage());
    $pageName = $paginator->getPageName();
    $pageSize = \App\Support\TablePagination::normalize(request()->query('per_page', $paginator->perPage()));
    $visiblePages = range(1, min(3, $last));
    if ($current > 3 && $current < $last - 2) {
        $visiblePages = array_merge($visiblePages, range(max(4, $current - 3), min($last - 3, $current + 3)));
    }
    $visiblePages = array_values(array_unique(array_merge($visiblePages, range(max(1, $last - 2), $last))));
@endphp
<nav class="table-pagination" role="navigation" aria-label="Table pagination">
    <div class="table-pagination-summary">
        <form method="GET" action="{{ url()->current() }}" class="table-pagination-page-form">
            @foreach (request()->query() as $name => $value)
                @if ($name !== $pageName && $name !== 'per_page')
                    @if (is_array($value))
                        @foreach ($value as $key => $nestedValue)
                            @if (!is_array($nestedValue))<input type="hidden" name="{{ $name }}[{{ $key }}]" value="{{ $nestedValue }}">@endif
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endif
            @endforeach
            <span>Page</span>
            <input class="table-pagination-page-input" type="number" name="{{ $pageName }}" value="{{ $current }}" min="1" max="{{ $last }}" aria-label="Current page" onfocus="this.select()">
            <span>of {{ $last }}</span>
            <button type="submit" class="sr-only">Go to page</button>
        </form>
        <span class="table-pagination-divider" aria-hidden="true"></span>
        <form method="GET" action="{{ url()->current() }}" class="table-pagination-size-form">
            @foreach (request()->query() as $name => $value)
                @if ($name !== $pageName && $name !== 'per_page')
                    @if (is_array($value))
                        @foreach ($value as $key => $nestedValue)
                            @if (!is_array($nestedValue))<input type="hidden" name="{{ $name }}[{{ $key }}]" value="{{ $nestedValue }}">@endif
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endif
            @endforeach
            <label for="table-page-size-{{ $pageName }}">Rows per page</label>
            <select id="table-page-size-{{ $pageName }}" name="per_page" onchange="this.form.submit()">
                @foreach (\App\Support\TablePagination::PAGE_SIZES as $size)
                    <option value="{{ $size }}" @selected($pageSize === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="table-pagination-navigation">
        @foreach ([['«', 1, $current === 1, 'First page'], ['‹', max(1, $current - 1), $current === 1, 'Previous page']] as [$icon, $page, $disabled, $label])
            @if ($disabled)<span class="table-pagination-arrow is-disabled" aria-disabled="true" aria-label="{{ $label }}">{{ $icon }}</span>
            @else<a class="table-pagination-arrow" href="{{ $paginator->url($page) }}" aria-label="{{ $label }}">{{ $icon }}</a>@endif
        @endforeach
        @php($previousVisiblePage = 0)
        @foreach ($visiblePages as $page)
            @if ($previousVisiblePage > 0 && $page > $previousVisiblePage + 1)<span class="table-pagination-ellipsis" aria-hidden="true">…</span>@endif
            @if ($page === $current)<span class="table-pagination-number is-current" aria-current="page">{{ $page }}</span>
            @else<a class="table-pagination-number" href="{{ $paginator->url($page) }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>@endif
            @php($previousVisiblePage = $page)
        @endforeach
        @foreach ([['›', min($last, $current + 1), $current === $last, 'Next page'], ['»', $last, $current === $last, 'Last page']] as [$icon, $page, $disabled, $label])
            @if ($disabled)<span class="table-pagination-arrow is-disabled" aria-disabled="true" aria-label="{{ $label }}">{{ $icon }}</span>
            @else<a class="table-pagination-arrow" href="{{ $paginator->url($page) }}" aria-label="{{ $label }}">{{ $icon }}</a>@endif
        @endforeach
    </div>
</nav>
