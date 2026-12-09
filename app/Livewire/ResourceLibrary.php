<?php

namespace App\Livewire;

use App\Models\ResourceDocument;
use App\Services\AuditLogger;
use App\Support\TablePagination;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class ResourceLibrary extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;
    use WithPagination;

    public string $search = '';
    public string $categoryFilter = '';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $category = '';
    public string $description = '';
    public string $externalUrl = '';
    public $upload = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = TablePagination::normalize($this->perPage);
        $this->resetPage();
    }

    public function newResource(): void
    {
        $this->authorize('resources.manage');
        $this->resetForm();
        $this->showForm = true;
    }

    public function editResource(int $id): void
    {
        $this->authorize('resources.manage');
        $resource = ResourceDocument::query()->findOrFail($id);
        $this->editingId = $resource->id;
        $this->name = $resource->name;
        $this->category = $resource->category;
        $this->description = (string) $resource->description;
        $this->externalUrl = (string) $resource->external_url;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('resources.manage');
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:4000'],
            'externalUrl' => ['nullable', 'url:http,https', 'max:2048'],
            'upload' => ['nullable', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,png,jpg,jpeg'],
        ]);
        if (! $this->editingId && ! $this->upload && blank($validated['externalUrl'])) {
            $this->addError('upload', 'Choose a private file or provide an HTTPS/HTTP reference link.');
            return;
        }

        $resource = $this->editingId
            ? ResourceDocument::query()->findOrFail($this->editingId)
            : new ResourceDocument(['uploaded_by' => auth()->id()]);
        $before = $resource->exists ? $resource->only(['name', 'category', 'description', 'external_url', 'is_active']) : [];
        $resource->fill([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'external_url' => $validated['externalUrl'] ?: null,
        ]);

        $previousPath = $resource->file_path;
        $storedPath = null;
        if ($this->upload) {
            $storedPath = $this->upload->store('resources', 'local');
            if (! $storedPath) {
                $this->addError('upload', 'The file could not be stored securely.');
                return;
            }
            $resource->file_path = $storedPath;
            $resource->original_filename = $this->upload->getClientOriginalName();
            $resource->mime_type = $this->upload->getMimeType();
            $resource->size_bytes = $this->upload->getSize();
        }

        try {
            DB::transaction(function () use ($resource, $before): void {
                $resource->save();
                app(AuditLogger::class)->record(
                    $this->editingId ? 'resources.updated' : 'resources.created',
                    $resource,
                    $before,
                    $resource->only(['name', 'category', 'description', 'external_url', 'is_active', 'original_filename']),
                );
            });
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
        if ($storedPath && $previousPath) {
            Storage::disk('local')->delete($previousPath);
        }
        $this->resetForm();
        session()->flash('resource_status', 'Resource saved.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorize('resources.manage');
        $resource = ResourceDocument::query()->findOrFail($id);
        $before = ['is_active' => $resource->is_active];
        $resource->is_active = ! $resource->is_active;
        $resource->save();
        app(AuditLogger::class)->record('resources.status_changed', $resource, $before, ['is_active' => $resource->is_active]);
    }

    public function download(int $id)
    {
        $this->authorize('resources.view');
        $resource = ResourceDocument::query()->where('is_active', true)->findOrFail($id);
        abort_unless($resource->file_path && Storage::disk('local')->exists($resource->file_path), 404);
        app(AuditLogger::class)->record('resources.downloaded', $resource);
        return Storage::disk('local')->download($resource->file_path, $resource->original_filename ?: $resource->name);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'category', 'description', 'externalUrl', 'upload']);
        $this->resetValidation();
    }

    public function render()
    {
        $query = ResourceDocument::query()->where('is_active', true)->orderBy('category')->orderBy('name');
        if (filled($this->search)) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'like', $term)->orWhere('description', 'like', $term)->orWhere('category', 'like', $term);
            });
        }
        if (filled($this->categoryFilter)) {
            $query->where('category', $this->categoryFilter);
        }

        return view('livewire.resource-library', [
            'resources' => $query->paginate(TablePagination::normalize($this->perPage)),
            'categories' => ResourceDocument::query()->where('is_active', true)->distinct()->orderBy('category')->pluck('category'),
        ])->layout('components.layouts.app', ['title' => 'Resources']);
    }
}
