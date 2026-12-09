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
<nav class="table-pagination" role="navigation" aria-label="Table pagination" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;width:100%;min-height:58px;padding:8px 16px;border:1px solid #ded9d6;border-radius:14px;background:#fff;color:#202124;font:12px/1.3 inherit;box-sizing:border-box">
    <div class="table-pagination-summary" style="display:flex;align-items:center;gap:12px;white-space:nowrap">
        <form method="GET" action="{{ url()->current() }}" class="table-pagination-page-form" style="display:flex;align-items:center;gap:7px;margin:0">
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
            <input class="table-pagination-page-input" type="number" name="{{ $pageName }}" value="{{ $current }}" min="1" max="{{ $last }}" aria-label="Current page" onfocus="this.select()" style="width:72px;height:32px;padding:0 7px;border:1px solid #ded9d6;border-radius:7px;background:#fff;color:#202124;text-align:center;font:inherit;box-sizing:border-box">
            <span>of {{ $last }}</span>
            <button type="submit" class="sr-only">Go to page</button>
        </form>
        <span class="table-pagination-divider" aria-hidden="true" style="width:1px;height:24px;background:#ded9d6"></span>
        <form method="GET" action="{{ url()->current() }}" class="table-pagination-size-form" style="display:flex;align-items:center;gap:8px;margin:0">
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
            <select id="table-page-size-{{ $pageName }}" name="per_page" onchange="this.form.submit()" style="min-width:60px;height:32px;padding:0 8px;border:1px solid #ded9d6;border-radius:7px;background:#fff;color:#202124;font:inherit">
                @foreach (\App\Support\TablePagination::PAGE_SIZES as $size)
                    <option value="{{ $size }}" @selected($pageSize === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="table-pagination-navigation" style="display:flex;align-items:center;gap:4px">
        @foreach ([['«', 1, $current === 1, 'First page'], ['‹', max(1, $current - 1), $current === 1, 'Previous page']] as [$icon, $page, $disabled, $label])
            @if ($disabled)<span class="table-pagination-arrow is-disabled" aria-disabled="true" aria-label="{{ $label }}" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#aaa6a3;background:#faf9f8;font-size:18px">{{ $icon }}</span>
            @else<a class="table-pagination-arrow" href="{{ $paginator->url($page) }}" aria-label="{{ $label }}" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px;text-decoration:none">{{ $icon }}</a>@endif
        @endforeach
        @php($previousVisiblePage = 0)
        @foreach ($visiblePages as $page)
            @if ($previousVisiblePage > 0 && $page > $previousVisiblePage + 1)<span class="table-pagination-ellipsis" aria-hidden="true" style="display:inline-flex;align-items:center;justify-content:center;min-width:28px;color:#766f6c">…</span>@endif
            @if ($page === $current)<span class="table-pagination-number is-current" aria-current="page" style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 7px;border-radius:8px;background:#f2efed;color:#202124;font-weight:600">{{ $page }}</span>
            @else<a class="table-pagination-number" href="{{ $paginator->url($page) }}" aria-label="Go to page {{ $page }}" style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 7px;border-radius:8px;color:#34302e;text-decoration:none">{{ $page }}</a>@endif
            @php($previousVisiblePage = $page)
        @endforeach
        @foreach ([['›', min($last, $current + 1), $current === $last, 'Next page'], ['»', $last, $current === $last, 'Last page']] as [$icon, $page, $disabled, $label])
            @if ($disabled)<span class="table-pagination-arrow is-disabled" aria-disabled="true" aria-label="{{ $label }}" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#aaa6a3;background:#faf9f8;font-size:18px">{{ $icon }}</span>
            @else<a class="table-pagination-arrow" href="{{ $paginator->url($page) }}" aria-label="{{ $label }}" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px;text-decoration:none">{{ $icon }}</a>@endif
        @endforeach
    </div>
</nav>
