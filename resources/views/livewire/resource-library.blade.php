<div class="space-y-4">
    <header class="page-header">
        <div><h1 class="page-title">Resources</h1><p class="page-description">Private commercial references, templates and internal guidance.</p></div>
        @can('resources.manage') <x-ui-button wire:click="newResource">Add resource</x-ui-button> @endcan
    </header>

    @if (session('resource_status')) <div class="alert alert-success" role="status">{{ session('resource_status') }}</div> @endif
    <section class="panel">
        <div class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_220px]">
            <label class="field-label">Search resources <input class="form-input mt-1 w-full" type="search" wire:model.live.debounce.300ms="search" placeholder="Name, category or description"></label>
            <label class="field-label">Category <select class="form-input mt-1 w-full" wire:model.live="categoryFilter"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach</select></label>
        </div>
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="data-table fit-workspace-table has-pinned-actions w-full" data-default-column-widths="36,16,12,12,24"><thead><tr><th data-min-width="180">Resource</th><th data-min-width="110">Category</th><th data-min-width="100">Type</th><th data-min-width="110">Updated</th><th class="text-right" data-min-width="240">Actions</th></tr></thead><tbody>
                @forelse($resources as $resource)
                    <tr><td><strong>{{ $resource->name }}</strong><div class="text-sm text-muted">{{ $resource->description }}</div></td><td>{{ $resource->category }}</td><td>{{ $resource->file_path ? strtoupper(pathinfo($resource->original_filename, PATHINFO_EXTENSION)) : 'External link' }}</td><td>{{ $resource->updated_at?->format('d M Y') }}</td><td><div class="row-actions">
                        @if($resource->file_path) <button class="ui-button button button-quiet button-sm" wire:click="download({{ $resource->id }})">Download</button> @elseif($resource->external_url) <a class="ui-button button button-quiet button-sm" href="{{ $resource->external_url }}" target="_blank" rel="noopener noreferrer">Open link</a> @endif
                        @can('resources.manage') <button class="ui-button button button-quiet button-sm" wire:click="editResource({{ $resource->id }})">Edit</button><button class="ui-button button button-quiet button-sm" wire:click="toggleActive({{ $resource->id }})">Archive</button> @endcan
                    </div></td></tr>
                @empty <tr><td colspan="5" class="empty-state">No resources match these filters.</td></tr> @endforelse
            </tbody></table>
        </div>
        <div class="table-pager">{{ $resources->links() }}</div>
    </section>

    @if($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" role="presentation" wire:click.self="$set('showForm', false)">
            <section class="panel panel-padded resource-dialog w-full max-w-xl space-y-4" role="dialog" aria-modal="true" aria-labelledby="resource-form-heading">
                <header><h2 id="resource-form-heading" class="section-title">{{ $editingId ? 'Edit resource' : 'Add resource' }}</h2><p class="text-sm text-muted">Files are stored privately and require sign-in to download.</p></header>
                <label class="field-label">Name <input class="form-input mt-1 w-full" wire:model="name" maxlength="180">@error('name')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field-label">Category <input class="form-input mt-1 w-full" wire:model="category" maxlength="80">@error('category')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field-label">Description <textarea class="form-input mt-1 w-full" wire:model="description" rows="3"></textarea>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field-label">External reference URL <input class="form-input mt-1 w-full" wire:model="externalUrl" type="url" placeholder="https://">@error('externalUrl')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field-label">Private file <input class="form-input mt-1 w-full" wire:model="upload" type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg">@error('upload')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div class="flex justify-end gap-2"><button class="ui-button button button-secondary" wire:click="$set('showForm', false)">Cancel</button><x-ui-button wire:click="save">Save resource</x-ui-button></div>
            </section>
        </div>
    @endif
</div>
