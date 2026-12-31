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
<nav class="table-pagination" role="navigation" aria-label="Table pagination">
    <div class="table-pagination-summary">
        <div class="table-pagination-page-form">
            <span>Page</span>
            <input class="table-pagination-page-input" type="number" min="1" max="{{ $last }}" value="{{ $current }}" aria-label="Current page" x-data="{ page: {{ $current }} }" x-model="page" x-on:keydown.enter.prevent="$wire.gotoPage(Math.min({{ $last }}, Math.max(1, Number(page) || 1)), '{{ $pageName }}')" x-on:change="$wire.gotoPage(Math.min({{ $last }}, Math.max(1, Number(page) || 1)), '{{ $pageName }}')" onfocus="this.select()">
            <span>of {{ $last }}</span>
            <button type="button" class="sr-only" wire:click="gotoPage({{ $current }}, '{{ $pageName }}')">Go to page</button>
        </div>
        <span class="table-pagination-divider" aria-hidden="true"></span>
        <label class="table-pagination-size-form" for="table-page-size-{{ $pageName }}">
            <span>Rows per page</span>
            <select id="table-page-size-{{ $pageName }}" wire:model.live="perPage" aria-label="Rows per page">
                @foreach (\App\Support\TablePagination::PAGE_SIZES as $size)
                    <option value="{{ $size }}">{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="table-pagination-navigation">
        <button type="button" class="table-pagination-arrow" wire:click="gotoPage(1, '{{ $pageName }}')" @disabled($current === 1) aria-label="First page">«</button>
        <button type="button" class="table-pagination-arrow" wire:click="previousPage('{{ $pageName }}')" @disabled($current === 1) aria-label="Previous page">‹</button>
        @php($previousVisiblePage = 0)
        @foreach ($visiblePages as $page)
            @if ($previousVisiblePage > 0 && $page > $previousVisiblePage + 1)<span class="table-pagination-ellipsis" aria-hidden="true">…</span>@endif
            @if ($page === $current)<span class="table-pagination-number is-current" aria-current="page">{{ $page }}</span>
            @else<button type="button" class="table-pagination-number" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" aria-label="Go to page {{ $page }}">{{ $page }}</button>@endif
            @php($previousVisiblePage = $page)
        @endforeach
        <button type="button" class="table-pagination-arrow" wire:click="nextPage('{{ $pageName }}')" @disabled($current === $last) aria-label="Next page">›</button>
        <button type="button" class="table-pagination-arrow" wire:click="gotoPage({{ $last }}, '{{ $pageName }}')" @disabled($current === $last) aria-label="Last page">»</button>
    </div>
</nav>
