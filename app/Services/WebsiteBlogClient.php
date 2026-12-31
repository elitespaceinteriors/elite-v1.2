<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Reads and writes posts on the company website through its blog API. */
final class WebsiteBlogClient
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function isConfigured(): bool
    {
        return $this->settings->hasSecret('blog.api_key');
    }

    public function siteHost(): string
    {
        return (string) parse_url($this->baseUrl(), PHP_URL_HOST);
    }

    public function ping(): void
    {
        $this->send('get', '/ping');
    }

    /** @return array{posts: list<array<string, mixed>>, total: int} */
    public function list(int $page, int $perPage, string $status = '', string $search = ''): array
    {
        $response = $this->send('get', '/posts', array_filter([
            'page' => $page, 'per_page' => $perPage, 'status' => $status, 'search' => trim($search),
        ], static fn (mixed $value): bool => $value !== ''));
        $body = $response->json();
        $rows = is_array($body) ? (array_is_list($body) ? $body : ($body['posts'] ?? $body['data'] ?? $body['items'] ?? null)) : null;
        if (! is_array($rows)) {
            throw new WebsiteBlogException('The website sent a post list this application does not understand.');
        }
        $posts = array_map($this->normalize(...), array_values(array_filter($rows, 'is_array')));
        $total = $body['total'] ?? $body['pagination']['total'] ?? $body['meta']['total'] ?? $body['found_posts'] ?? $response->header('X-WP-Total');
        if (! is_numeric($total)) {
            // Without a total, offer one more page whenever this one is full.
            $total = ($page - 1) * $perPage + count($posts) + (count($posts) >= $perPage ? 1 : 0);
        }

        return ['posts' => $posts, 'total' => (int) $total];
    }

    /** @return array<string, mixed> The content is null when the website does not provide it. */
    public function find(int $id): array
    {
        $post = $this->post($this->send('get', '/posts/'.$id));
        if ($post['content'] === null && $post['status'] === 'publish') {
            $post = array_replace($post, $this->publicText($id));
        }

        return $post;
    }

    /**
     * The blog API leaves out the text, but WordPress publishes the text of live posts. No key is sent.
     *
     * @return array<string, string>
     */
    private function publicText(int $id): array
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->get(preg_replace('#/esi/v1$#', '/wp/v2', $this->baseUrl()).'/posts/'.$id, ['_fields' => 'id,modified_gmt,content', 'fresh' => Str::random(32)]);
        } catch (ConnectionException) {
            return [];
        }
        $content = $response->successful() ? $response->json('content.rendered') : null;

        return is_string($content) && ! $response->json('content.protected')
            ? ['content' => trim($content), 'modified' => (string) $response->json('modified_gmt')]
            : [];
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    public function create(array $fields): array
    {
        return $this->post($this->send('post', '/posts', $fields));
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    public function update(int $id, array $fields): array
    {
        return $this->post($this->send('put', '/posts/'.$id, $fields));
    }

    /** Moves the post to the website's Trash. Permanent deletion is deliberately not offered. */
    public function trash(int $id): void
    {
        $this->send('delete', '/posts/'.$id);
    }

    /** @param array<string, mixed> $data */
    private function send(string $method, string $path, array $data = []): Response
    {
        $key = (string) $this->settings->get('blog.api_key');
        if ($key === '') {
            throw new WebsiteBlogException('The website blog is not connected yet.');
        }

        if ($method === 'get') {
            // The website's cache stores answers by address, even private ones. A random address avoids
            // old answers and keeps drafts from being stored at an address others could guess.
            $data['fresh'] = Str::random(32);
        }

        try {
            // Redirects are not followed because the key header would be sent to the new address.
            // Writes are never retried: a repeated create would publish the post twice.
            $response = Http::withHeaders(['X-ESI-API-Key' => $key])
                ->acceptJson()->asJson()->withoutRedirecting()
                ->connectTimeout(5)->timeout($method === 'get' ? 15 : 45)
                ->{$method}($this->baseUrl().$path, $data);
        } catch (ConnectionException) {
            throw new WebsiteBlogException($method === 'get'
                ? 'The website could not be reached. Try again in a moment.'
                : 'The website did not answer in time, so the change may or may not have been saved. Check the post list before trying again.');
        }

        if ($response->successful()) {
            return $response;
        }

        $reason = Str::limit(trim(strip_tags(html_entity_decode((string) $response->json('message'), ENT_QUOTES | ENT_HTML5))), 200);
        throw new WebsiteBlogException(match (true) {
            in_array($response->status(), [401, 403], true) => 'The website refused the API key. Ask an administrator to check it.',
            $response->status() === 404 => 'This post no longer exists on the website.',
            $response->status() === 429 => 'The website is receiving too many requests. Wait a minute and try again.',
            $response->clientError() && $reason !== '' => 'The website did not accept the request: '.$reason,
            default => 'The website reported an error (code '.$response->status().'). Try again in a moment.',
        });
    }

    /** @return array<string, mixed> */
    private function post(Response $response): array
    {
        $body = $response->json();
        $row = is_array($body) ? ($body['post'] ?? $body['data'] ?? $body) : null;
        $post = is_array($row) ? $this->normalize($row) : null;
        if ($post === null || $post['id'] < 1) {
            throw new WebsiteBlogException('The website answered, but without the post details. Check the post list to see the result.');
        }

        return $post;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalize(array $row): array
    {
        $image = $row['featured_image_url'] ?? $row['featured_image'] ?? $row['featured'] ?? null;
        $image = is_array($image) ? ($image['url'] ?? $image['src'] ?? null) : $image;

        return [
            'id' => (int) ($row['id'] ?? $row['ID'] ?? 0),
            'title' => html_entity_decode($this->text($row['title'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'content' => isset($row['content']) ? $this->text($row['content']) : null,
            'excerpt' => html_entity_decode(trim(strip_tags($this->text($row['excerpt'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'status' => (string) ($row['status'] ?? ''),
            'categories' => $this->names($row['categories'] ?? []),
            'tags' => $this->names($row['tags'] ?? []),
            'image' => $this->webAddress($image),
            'link' => $this->webAddress($row['link'] ?? $row['url'] ?? $row['permalink'] ?? null),
            'date' => is_string($row['date'] ?? null) ? $row['date'] : '',
            'modified' => is_string($row['modified'] ?? null) ? $row['modified'] : '',
        ];
    }

    private function text(mixed $value): string
    {
        $value = is_array($value) ? ($value['raw'] ?? $value['rendered'] ?? '') : $value;

        return is_scalar($value) ? (string) $value : '';
    }

    /** @return list<string> */
    private function names(mixed $terms): array
    {
        $terms = is_string($terms) ? explode(',', $terms) : (is_array($terms) ? $terms : []);
        $names = array_map(static fn (mixed $term): string => trim(html_entity_decode((string) (is_array($term) ? ($term['name'] ?? $term['id'] ?? '') : (is_scalar($term) ? $term : '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $terms);

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => $name !== '')));
    }

    private function webAddress(mixed $value): string
    {
        return is_string($value) && preg_match('#^https?://#i', $value) === 1 ? $value : '';
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.website_blog.url'), '/');
    }
}
