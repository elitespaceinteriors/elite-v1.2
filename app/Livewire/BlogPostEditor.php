<?php

namespace App\Livewire;

use App\Models\WebsiteBlogText;
use App\Services\AuditLogger;
use App\Services\ModuleConfigurationService;
use App\Services\WebsiteBlogClient;
use App\Services\WebsiteBlogException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BlogPostEditor extends Component
{
    #[Locked]
    public ?int $postId = null;
    /** @var array<string, mixed> The post as it was when opened; only differences are sent back. */
    #[Locked]
    public array $original = [];
    #[Locked]
    public string $loadError = '';
    /** Where the text came from: website, copy (last saved from here) or missing. */
    #[Locked]
    public string $textSource = 'website';

    public string $title = '';
    public string $content = '';
    public string $excerpt = '';
    public string $categories = '';
    public string $tags = '';
    public string $imageUrl = '';
    public string $publishDate = '';
    public bool $private = false;
    public string $notice = '';
    public string $noticeTone = 'success';

    public function boot(ModuleConfigurationService $modules): void
    {
        abort_unless($modules->isEnabled('blog'), 404);
        Gate::authorize('blog.write');
    }

    public function mount(WebsiteBlogClient $blog, ?int $postId = null): void
    {
        $this->notice = (string) session('blog_status', '');
        if (! $blog->isConfigured()) {
            $this->loadError = 'The website blog is not connected yet.';

            return;
        }
        if ($postId === null) {
            return;
        }
        $this->postId = $postId;
        try {
            $this->fillFrom($blog->find($postId));
        } catch (WebsiteBlogException $exception) {
            $this->loadError = $exception->getMessage();
        }
    }

    public function save(string $action, WebsiteBlogClient $blog, AuditLogger $audit): void
    {
        abort_unless(in_array($action, ['draft', 'pending', 'publish', 'update'], true), 404);
        abort_if($this->loadError !== '' || ($action === 'update' && $this->postId === null), 409);
        $this->notice = '';
        if ($action === 'publish' || ($this->postId !== null && $this->isLive($this->original['status']))) {
            Gate::authorize('blog.publish');
        }

        $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => [$this->textSource === 'missing' ? 'nullable' : 'required', 'string', 'max:500000', $this->contentRule(...)],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'categories' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'string', 'max:500'],
            'imageUrl' => ['nullable', 'url:https', 'max:2048'],
            'publishDate' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'content.required' => 'Write the post before saving.',
            'imageUrl.url' => 'Enter a full image address starting with https://.',
        ], ['imageUrl' => 'image address', 'publishDate' => 'publish date']);

        $fields = $this->changedFields();
        $status = match ($action) {
            'publish' => $this->private ? 'private' : 'publish',
            'update' => null,
            default => $action,
        };
        // Visibility can be switched on a post that is already on the website.
        if ($action === 'update' && in_array($this->original['status'], ['publish', 'private'], true)) {
            $status = $this->private ? 'private' : 'publish';
        }
        if ($status !== null && $status !== ($this->original['status'] ?? null)) {
            $fields['status'] = $status;
        }

        try {
            if ($this->postId === null) {
                $post = $blog->create($fields);
            } else {
                $current = $blog->find($this->postId);
                if ($this->fingerprint($current) !== $this->original['fingerprint']) {
                    $this->warn('Someone changed this post on the website after you opened it. Copy your text, then reload the page.');

                    return;
                }
                if ($fields === []) {
                    $this->notice = 'There are no changes to save.';
                    $this->dispatch('blog-saved');

                    return;
                }
                $blog->update($this->postId, $fields);
                $post = $blog->find($this->postId);
            }
        } catch (WebsiteBlogException $exception) {
            $this->warn($exception->getMessage());

            return;
        }

        $audit->record(
            $this->postId === null ? 'blog.post_created' : 'blog.post_updated', null,
            $this->postId === null ? [] : ['title' => $this->original['title'], 'status' => $this->original['status']],
            ['title' => $post['title'], 'status' => $post['status']],
            ['post_id' => $post['id'], 'changed_fields' => array_keys($fields)],
        );

        if ($this->content !== '') {
            WebsiteBlogText::query()->updateOrCreate(['post_id' => $post['id']], ['content' => $this->content]);
        }

        $message = match ($post['status']) {
            'publish' => $action === 'publish' ? 'Post published on the website.' : 'Post updated on the website.',
            'private' => 'Post saved as private on the website.',
            'future' => 'Post scheduled on the website.',
            'pending' => 'Post saved for review.',
            default => 'Draft saved on the website.',
        };
        $this->dispatch('blog-saved');
        if ($this->postId === null) {
            session()->flash('blog_status', $message);
            $this->redirectRoute('blog.edit', ['postId' => $post['id']]);

            return;
        }
        $this->fillFrom($post, keepContent: true);
        $this->notice = $message;
        $this->noticeTone = 'success';
    }

    public function render(WebsiteBlogClient $blog): mixed
    {
        $status = (string) ($this->original['status'] ?? '');

        return view('livewire.blog-post-editor', [
            'status' => $status,
            'live' => $this->isLive($status),
            'canPublish' => auth()->user()->can('blog.publish'),
            'siteHost' => $blog->siteHost(),
        ])->layout('components.layouts.app', ['title' => $this->postId ? 'Edit blog post' : 'New blog post']);
    }

    /** @param array<string, mixed> $post */
    private function fingerprint(array $post): string
    {
        return hash('sha256', (string) json_encode(array_intersect_key($post, array_flip(['title', 'excerpt', 'status', 'categories', 'tags', 'image', 'date', 'modified']))));
    }

    private function isLive(string $status): bool
    {
        return in_array($status, ['publish', 'private', 'future'], true);
    }

    private function warn(string $message): void
    {
        $this->notice = $message;
        $this->noticeTone = 'warning';
    }

    /** @param array<string, mixed> $post */
    private function fillFrom(array $post, bool $keepContent = false): void
    {
        $this->title = $post['title'];
        // The website may reformat the HTML. Keep the text on screen as the user wrote it.
        if (! $keepContent) {
            $copy = $post['content'] === null ? WebsiteBlogText::query()->where('post_id', $post['id'])->value('content') : null;
            $this->content = $post['content'] ?? $copy ?? '';
            $this->textSource = $post['content'] !== null ? 'website' : ($copy !== null ? 'copy' : 'missing');
        } elseif ($this->content !== '' && $this->textSource === 'missing') {
            $this->textSource = 'copy';
        }
        $this->excerpt = $post['excerpt'];
        $this->categories = implode(', ', $post['categories']);
        $this->tags = implode(', ', $post['tags']);
        $this->imageUrl = $post['image'];
        $this->private = $post['status'] === 'private';
        $this->publishDate = '';
        if ($post['date'] !== '') {
            try {
                $date = Carbon::parse($post['date'], config('app.timezone'))->setTimezone(config('app.timezone'));
                // WordPress gives an unpublished post its last-saved date, which is not a chosen publish date.
                $this->publishDate = $this->isLive($post['status']) || $date->isFuture() ? $date->format('Y-m-d\TH:i') : '';
            } catch (\Throwable) {
                // An unreadable date is left blank and is only sent if the user enters one.
            }
        }
        $this->original = [
            'status' => $post['status'], 'fingerprint' => $this->fingerprint($post), 'link' => $post['link'], 'title' => $this->title,
            'content' => $this->content, 'excerpt' => $this->excerpt, 'categories' => $this->categories, 'tags' => $this->tags,
            'imageUrl' => $this->imageUrl, 'publishDate' => $this->publishDate,
        ];
    }

    /** @return array<string, mixed> */
    private function changedFields(): array
    {
        $values = [
            'title' => ['title', trim($this->title)],
            'content' => ['content', $this->content],
            'excerpt' => ['excerpt', trim($this->excerpt)],
            'categories' => ['categories', $this->terms($this->categories)],
            'tags' => ['tags', $this->terms($this->tags)],
            'imageUrl' => ['featured_image_url', trim($this->imageUrl)],
            'publishDate' => ['date', $this->publishDate === '' ? '' : Carbon::createFromFormat('Y-m-d\TH:i', $this->publishDate, config('app.timezone'))->toIso8601String()],
        ];
        $fields = [];
        foreach ($values as $property => [$name, $value]) {
            if (trim((string) $this->{$property}) === trim((string) ($this->original[$property] ?? ''))) {
                continue;
            }
            if ($value === '' && in_array($name, ['featured_image_url', 'date'], true)) {
                continue; // The website API has no documented way to remove these.
            }
            $fields[$name] = $value;
        }

        return $fields;
    }

    /** @return list<string> */
    private function terms(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), static fn (string $term): bool => $term !== '')));
    }

    private function contentRule(string $attribute, mixed $value, \Closure $fail): void
    {
        $html = (string) $value;
        if (trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5), " \n\r\t\v\0\u{A0}") === '' && ! preg_match('/<(img|iframe|video|figure)\b/i', $html)) {
            $fail('Write the post before saving.');

            return;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach ($document->getElementsByTagName('*') as $element) {
            $unsafe = in_array(strtolower($element->nodeName), ['script', 'object', 'embed', 'base', 'meta'], true);
            foreach ($element->attributes ?? [] as $attributeNode) {
                $unsafe = $unsafe || str_starts_with(strtolower($attributeNode->nodeName), 'on')
                    || preg_match('/^(javascript|vbscript|data:text)/i', (string) preg_replace('/[\x00-\x20]+/', '', $attributeNode->nodeValue)) === 1;
            }
            if ($unsafe) {
                $fail('The post contains a script, which cannot be saved from here. Remove it, or edit this post in WordPress.');

                return;
            }
        }
    }
}
