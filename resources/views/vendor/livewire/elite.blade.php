@php
    $current = $paginator->currentPage();
    $last = max(1, $paginator->lastPage());
    $pageName = $paginator->getPageName();
    $visiblePages = range(1, min(3, $last));
    if ($current > 3 && $current < $last - 2) {
        $visiblePages = array_merge($visiblePages, range(max(4, $current - 3), min($last - 3, $current + 3)));
    }
    $visiblePages = array_values(array_unique(array_merge($visiblePages, range(max(1, $last - 2), $last))));
@endphp
<nav class="table-pagination" role="navigation" aria-label="Table pagination" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;width:100%;min-height:58px;padding:8px 16px;border:1px solid #ded9d6;border-radius:14px;background:#fff;color:#202124;font:12px/1.3 inherit;box-sizing:border-box">
    <div class="table-pagination-summary" style="display:flex;align-items:center;gap:12px;white-space:nowrap">
        <div class="table-pagination-page-form" style="display:flex;align-items:center;gap:7px;margin:0">
            <span>Page</span>
            <input class="table-pagination-page-input" type="number" min="1" max="{{ $last }}" value="{{ $current }}" aria-label="Current page" x-data="{ page: {{ $current }} }" x-model="page" x-on:keydown.enter.prevent="$wire.gotoPage(Math.min({{ $last }}, Math.max(1, Number(page) || 1)), '{{ $pageName }}')" x-on:change="$wire.gotoPage(Math.min({{ $last }}, Math.max(1, Number(page) || 1)), '{{ $pageName }}')" onfocus="this.select()" style="width:56px;height:32px;padding:0 5px;border:1px solid #ded9d6;border-radius:7px;background:#fff;color:#202124;text-align:center;font:inherit;box-sizing:border-box">
            <span>of {{ $last }}</span>
            <button type="button" class="sr-only" wire:click="gotoPage({{ $current }}, '{{ $pageName }}')">Go to page</button>
        </div>
        <span class="table-pagination-divider" aria-hidden="true" style="width:1px;height:24px;background:#ded9d6"></span>
        <label class="table-pagination-size-form" for="table-page-size-{{ $pageName }}" style="display:flex;align-items:center;gap:8px;margin:0">
            <span>Rows per page</span>
            <select id="table-page-size-{{ $pageName }}" wire:model.live="perPage" aria-label="Rows per page" style="min-width:60px;height:32px;padding:0 8px;border:1px solid #ded9d6;border-radius:7px;background:#fff;color:#202124;font:inherit">
                @foreach (\App\Support\TablePagination::PAGE_SIZES as $size)
                    <option value="{{ $size }}">{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="table-pagination-navigation" style="display:flex;align-items:center;gap:4px">
        <button type="button" class="table-pagination-arrow" wire:click="gotoPage(1, '{{ $pageName }}')" @disabled($current === 1) aria-label="First page" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px">«</button>
        <button type="button" class="table-pagination-arrow" wire:click="previousPage('{{ $pageName }}')" @disabled($current === 1) aria-label="Previous page" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px">‹</button>
        @php($previousVisiblePage = 0)
        @foreach ($visiblePages as $page)
            @if ($previousVisiblePage > 0 && $page > $previousVisiblePage + 1)<span class="table-pagination-ellipsis" aria-hidden="true" style="display:inline-flex;align-items:center;justify-content:center;min-width:28px;color:#766f6c">…</span>@endif
            @if ($page === $current)<span class="table-pagination-number is-current" aria-current="page" style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 7px;border-radius:8px;background:#f2efed;color:#202124;font-weight:600">{{ $page }}</span>
            @else<button type="button" class="table-pagination-number" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" aria-label="Go to page {{ $page }}" style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 7px;border-radius:8px;color:#34302e">{{ $page }}</button>@endif
            @php($previousVisiblePage = $page)
        @endforeach
        <button type="button" class="table-pagination-arrow" wire:click="nextPage('{{ $pageName }}')" @disabled($current === $last) aria-label="Next page" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px">›</button>
        <button type="button" class="table-pagination-arrow" wire:click="gotoPage({{ $last }}, '{{ $pageName }}')" @disabled($current === $last) aria-label="Last page" style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid #ded9d6;border-radius:8px;color:#34302e;background:#fff;font-size:18px">»</button>
    </div>
</nav>
