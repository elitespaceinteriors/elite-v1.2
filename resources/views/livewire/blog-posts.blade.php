<div>
    <div class="page-header">
        <div><div class="eyebrow">Website</div><h1 class="page-title">Blog</h1><p class="page-description">Posts on {{ $siteHost }}. Changes here go straight to the website.</p></div>
        @if($configured)@can('blog.write')<div class="page-actions"><a class="ui-button button button-primary" href="{{ route('blog.create') }}">New post</a></div>@endcan @endif
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif

    <section class="panel" style="margin-top:14px" aria-label="Blog posts">
        @if(! $configured)
            <div class="empty-state" style="padding:48px 20px;text-align:center">
                <h2 class="font-semibold">Connect the website first</h2>
                @can('administration.system.manage')
                    <p class="help-text" style="margin:6px 0 16px">Add the blog API key from WordPress to see and write posts.</p>
                    <a class="ui-button button button-primary" href="{{ route('admin.operations.settings', ['section' => 'blog']) }}">Add API key</a>
                @else
                    <p class="help-text" style="margin-top:6px">Ask an administrator to add the blog API key.</p>
                @endcan
            </div>
        @else
            <div class="toolbar">
                <input class="search-input" type="search" wire:model.live.debounce.500ms="search" maxlength="200" placeholder="Search posts" aria-label="Search posts">
                <select class="filter-select" wire:model.live="status" aria-label="Post status"><option value="">All statuses</option>@foreach(\App\Livewire\BlogPosts::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                @if($search !== '' || $status !== '')<button type="button" class="ui-button button button-quiet button-sm" wire:click="clearFilters">Clear</button>@endif
                <span class="help-text" wire:loading.delay wire:target="search,status,trash,clearFilters">Loading…</span>
                @if($error === '')<span class="toolbar-count">{{ number_format($posts->total()) }} {{ \Illuminate\Support\Str::plural('post', $posts->total()) }}</span>@endif
            </div>
            @if($error !== '')
                <div class="empty-state" style="padding:48px 20px;text-align:center"><p>{{ $error }}</p><button type="button" class="ui-button button" style="margin-top:14px" wire:click="$refresh">Try again</button></div>
            @else
                <div class="table-wrap fit-workspace-scroll">
                    <table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="38,18,14,12,18">
                        <thead><tr><th scope="col" data-min-width="200">Title</th><th scope="col" data-min-width="120">Categories</th><th scope="col" data-min-width="140">Status</th><th scope="col" data-min-width="104">Date</th><th scope="col" class="text-right" data-min-width="196">Actions</th></tr></thead>
                        <tbody>
                            @forelse($posts as $post)
                                @php($name = $post['title'] !== '' ? $post['title'] : 'Untitled post')
                                <tr wire:key="post-{{ $post['id'] }}">
                                    <td>@can('blog.write')<a class="font-semibold text-brand hover:underline" href="{{ route('blog.edit', $post['id']) }}">{{ $name }}</a>@else<strong>{{ $name }}</strong>@endcan
                                        @if($post['excerpt'] !== '')<div class="muted cell-clamp">{{ $post['excerpt'] }}</div>@endif</td>
                                    <td>{{ $post['categories'] ? implode(', ', $post['categories']) : '—' }}</td>
                                    <td><x-ui-status :status="$post['status']" :label="\App\Livewire\BlogPosts::STATUSES[$post['status']] ?? ($post['status'] === 'future' ? 'Scheduled' : null)" /></td>
                                    <td class="whitespace-nowrap">{{ $post['date'] !== '' && strtotime($post['date']) ? \Illuminate\Support\Carbon::parse($post['date'])->format('d M Y') : '—' }}</td>
                                    <td><div class="row-actions">
                                        @if($post['link'] !== '' && $post['status'] === 'publish')<a class="ui-button button button-quiet button-sm" href="{{ $post['link'] }}" target="_blank" rel="noopener noreferrer" aria-label="View {{ $name }} on the website">View</a>@endif
                                        @can('blog.write')<a class="ui-button button button-quiet button-sm" href="{{ route('blog.edit', $post['id']) }}" aria-label="Edit {{ $name }}">Edit</a>@endcan
                                        @can('blog.delete')<button type="button" class="ui-button button button-quiet button-sm" wire:click="trash({{ $post['id'] }})" wire:confirm="Move this post to Trash? It will disappear from the website. You can restore it in WordPress." wire:loading.attr="disabled" aria-label="Move {{ $name }} to Trash">Trash</button>@endcan
                                    </div></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty-state">{{ $search !== '' || $status !== '' ? 'No posts match these filters.' : 'No posts yet.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="table-pager">{{ $posts->links() }}</div>
            @endif
        @endif
    </section>
</div>
