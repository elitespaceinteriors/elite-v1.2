<?php

namespace App\Livewire;

use App\Models\WebsiteBlogText;
use App\Services\AuditLogger;
use App\Services\ModuleConfigurationService;
use App\Services\WebsiteBlogClient;
use App\Services\WebsiteBlogException;
use App\Support\TablePagination;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class BlogPosts extends Component
{
    use WithPagination;

    public const STATUSES = ['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending review', 'private' => 'Private'];

    #[Url(except: '')]
    public string $search = '';
    #[Url(except: '')]
    public string $status = '';
    #[Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public string $notice = '';
    public string $noticeTone = 'success';

    public function boot(ModuleConfigurationService $modules): void
    {
        abort_unless($modules->isEnabled('blog'), 404);
        Gate::authorize('blog.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status']);
        $this->resetPage();
    }

    public function trash(int $id, WebsiteBlogClient $blog, AuditLogger $audit): void
    {
        Gate::authorize('blog.delete');
        try {
            $post = $blog->find($id);
            $blog->trash($id);
        } catch (WebsiteBlogException $exception) {
            $this->notice = $exception->getMessage();
            $this->noticeTone = 'warning';

            return;
        }
        WebsiteBlogText::query()->where('post_id', $id)->delete();
        $audit->record('blog.post_trashed', null, ['title' => $post['title'], 'status' => $post['status']], [], ['post_id' => $id]);
        $this->notice = 'Post moved to Trash on the website.';
        $this->noticeTone = 'success';
    }

    public function render(WebsiteBlogClient $blog): mixed
    {
        $this->perPage = TablePagination::normalize($this->perPage);
        $status = array_key_exists($this->status, self::STATUSES) ? $this->status : '';
        $configured = $blog->isConfigured();
        $error = '';
        $result = ['posts' => [], 'total' => 0];
        if ($configured) {
            try {
                $result = $blog->list($this->getPage(), $this->perPage, $status, mb_substr($this->search, 0, 200));
            } catch (WebsiteBlogException $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('livewire.blog-posts', [
            'posts' => new LengthAwarePaginator($result['posts'], $result['total'], $this->perPage, $this->getPage(), ['path' => route('blog.index')]),
            'configured' => $configured,
            'error' => $error,
            'siteHost' => $blog->siteHost(),
        ])->layout('components.layouts.app', ['title' => 'Blog']);
    }
}
