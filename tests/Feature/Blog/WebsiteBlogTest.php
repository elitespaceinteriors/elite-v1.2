<?php

namespace Tests\Feature\Blog;

use App\Livewire\BlogPostEditor;
use App\Livewire\BlogPosts;
use App\Livewire\OperationsSettings;
use App\Models\AuditEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteBlogTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://elitespaceinteriors.com/wp-json/esi/v1';
    private const KEY = 'synthetic-test-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
    }

    public function test_key_is_stored_encrypted_and_checked_with_the_website(): void
    {
        Http::fake([self::API.'/ping*' => Http::response(['ok' => true])]);
        Livewire::actingAs($this->admin())->test(OperationsSettings::class)
            ->call('selectSection', 'Website blog')
            ->set('form.blog__api_key', self::KEY)->call('save')->assertHasNoErrors()
            ->assertSet('form.blog__api_key', '')->assertDontSee(self::KEY)
            ->call('testBlog')->assertSee('Connected.');

        $this->assertStringNotContainsString(self::KEY, (string) SystemSetting::query()->where('key', 'blog.api_key')->value('value'));
        $this->assertStringNotContainsString(self::KEY, AuditEvent::query()->get()->toJson());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-ESI-API-Key', self::KEY));
    }

    public function test_page_asks_for_a_key_and_makes_no_request_without_one(): void
    {
        $this->actingAs($this->admin())->get('/blog')->assertOk()->assertSee('Connect the website first');
        $this->actingAs($this->admin())->get('/blog/create')->assertOk()->assertSee('not connected yet');
        Http::assertNothingSent();
    }

    public function test_list_reads_common_response_shapes_and_passes_filters(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts?*' => Http::sequence()
            ->push(['posts' => [$this->samplePost(['title' => 'Fa&ccedil;ade notes'])], 'total' => 31])
            ->push([['id' => 8, 'title' => ['rendered' => 'Second shape'], 'status' => 'draft', 'categories' => [['id' => 2, 'name' => 'Office &amp; Work']]]], 200, ['X-WP-Total' => '1'])]);

        Livewire::actingAs($user)->test(BlogPosts::class)->assertSee('Façade notes')->assertSee('31 posts')
            ->set('status', 'draft')->assertSee('Second shape')->assertSee('Office & Work');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'status=draft') && str_contains($request->url(), 'per_page=10'));
    }

    public function test_new_post_sends_the_documented_fields_and_is_audited(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts' => Http::response($this->samplePost(), 201)]);

        Livewire::actingAs($user)->test(BlogPostEditor::class)
            ->set('title', 'Synthetic post')->set('content', '<p>Hello</p>')->set('categories', 'Façade Works, Offices, ')->set('tags', 'facade')
            ->set('imageUrl', 'https://example.com/photo.jpg')->set('publishDate', '2027-01-05T10:00')
            ->call('save', 'publish')->assertHasNoErrors()->assertRedirect(route('blog.edit', 7));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data() === [
            'title' => 'Synthetic post', 'content' => '<p>Hello</p>', 'categories' => ['Façade Works', 'Offices'], 'tags' => ['facade'],
            'featured_image_url' => 'https://example.com/photo.jpg', 'date' => '2027-01-05T10:00:00+05:30', 'status' => 'publish',
        ]);
        $this->assertDatabaseHas('audit_events', ['action' => 'blog.post_created']);
    }

    public function test_update_sends_only_what_changed(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts/7*' => Http::response(['post' => $this->samplePost()])]);

        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])
            ->assertSet('title', 'Synthetic post')->set('title', 'Better title')
            ->call('save', 'update')->assertHasNoErrors()->assertSee('Post updated on the website.');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->data() === ['title' => 'Better title']);
    }

    public function test_old_draft_does_not_show_its_saved_date_as_the_publish_date(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts/7*' => Http::response($this->samplePost(['status' => 'draft', 'date' => '2020-01-01T10:00:00']))]);

        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])->assertSet('publishDate', '')
            ->call('save', 'publish')->assertHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->data() === ['status' => 'publish']);
    }

    public function test_live_post_text_comes_from_the_public_address_without_the_key(): void
    {
        $user = $this->connectedAdmin();
        $post = $this->samplePost(['featured' => 'https://elitespaceinteriors.com/a.jpg']);
        unset($post['content'], $post['modified']);
        Http::fake([self::API.'/posts/7*' => Http::response(['ok' => true, 'post' => $post]),
            'https://elitespaceinteriors.com/wp-json/wp/v2/posts/7?*' => Http::response(['id' => 7, 'modified_gmt' => '2026-12-30T10:00:00', 'content' => ['rendered' => "<p>Live text</p>\n", 'protected' => false]])]);

        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])
            ->assertSet('content', '<p>Live text</p>')->assertSet('imageUrl', 'https://elitespaceinteriors.com/a.jpg')
            ->set('title', 'Better title')->call('save', 'update')->assertHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->data() === ['title' => 'Better title']);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/wp/v2/') && $request->hasHeader('X-ESI-API-Key'));
    }

    public function test_drafts_reopen_with_the_text_saved_here_and_unknown_text_is_never_overwritten(): void
    {
        $user = $this->connectedAdmin();
        $draft = $this->samplePost(['status' => 'draft']);
        unset($draft['content'], $draft['modified']);
        Http::fake([self::API.'/posts' => Http::response(['ok' => true, 'post' => $draft], 201), self::API.'/posts/7*' => Http::response(['ok' => true, 'post' => $draft])]);

        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])->assertSet('textSource', 'missing')
            ->assertSee('Leave this empty to keep the text')->set('title', 'Renamed')->call('save', 'draft')->assertHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->data() === ['title' => 'Renamed']);

        Livewire::actingAs($user)->test(BlogPostEditor::class)->set('title', 'Synthetic post')->set('content', '<p>My draft</p>')->call('save', 'draft')->assertRedirect();
        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])->assertSet('content', '<p>My draft</p>')->assertSet('textSource', 'copy');
    }

    public function test_every_read_uses_a_new_address_so_the_website_cache_is_bypassed(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts/7*' => Http::response($this->samplePost())]);
        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])->set('title', 'Better title')->call('save', 'update')->assertHasNoErrors();

        $reads = Http::recorded(fn (Request $request): bool => $request->method() === 'GET')->map(fn (array $pair): string => $pair[0]->url());
        $this->assertCount(3, $reads);
        $this->assertCount(3, $reads->unique());
        $this->assertTrue($reads->every(fn (string $url): bool => preg_match('/fresh=\w{32}$/', $url) === 1));
    }

    public function test_update_stops_when_the_post_changed_on_the_website(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts/7*' => Http::sequence()->push($this->samplePost())->push($this->samplePost(['modified' => '2026-12-31T11:00:00']))]);

        Livewire::actingAs($user)->test(BlogPostEditor::class, ['postId' => 7])->set('title', 'Better title')
            ->call('save', 'update')->assertSee('Someone changed this post')->assertSet('title', 'Better title');
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PUT');
    }

    public function test_writers_can_draft_but_not_publish_or_change_live_posts(): void
    {
        $this->connectedAdmin();
        $writer = $this->userWith(['blog.view', 'blog.write']);
        Http::fake([self::API.'/posts/7*' => Http::response($this->samplePost()), self::API.'/posts' => Http::response($this->samplePost(['status' => 'draft']), 201)]);

        Livewire::actingAs($writer)->test(BlogPostEditor::class)->set('title', 'Idea')->set('content', '<p>Text</p>')->call('save', 'publish')->assertForbidden();
        Livewire::actingAs($writer)->test(BlogPostEditor::class, ['postId' => 7])->call('save', 'draft')->assertForbidden();
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
        Livewire::actingAs($writer)->test(BlogPostEditor::class)->set('title', 'Idea')->set('content', '<p>Text</p>')->call('save', 'draft')->assertRedirect();
        Livewire::actingAs($this->userWith(['blog.view'], '6'))->test(BlogPostEditor::class)->assertForbidden();
        $this->actingAs($this->userWith([], '7'))->get('/blog')->assertForbidden();
    }

    public function test_trash_needs_permission_and_never_forces_deletion(): void
    {
        $admin = $this->connectedAdmin();
        Http::fake([self::API.'/posts/7*' => Http::response($this->samplePost()), self::API.'/posts?*' => Http::response(['posts' => [], 'total' => 0])]);
        Livewire::actingAs($this->userWith(['blog.view']))->test(BlogPosts::class)->call('trash', 7)->assertForbidden();
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'DELETE');

        Livewire::actingAs($admin)->test(BlogPosts::class)->call('trash', 7)->assertSee('moved to Trash');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && ! str_contains($request->url().$request->body(), 'force'));
        $this->assertDatabaseHas('audit_events', ['action' => 'blog.post_trashed']);
    }

    public function test_scripts_and_empty_posts_are_rejected(): void
    {
        $user = $this->connectedAdmin();
        foreach (['<p>x</p><script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<a href="java&#10;script:alert(1)">x</a>', '<p>&nbsp;</p>'] as $content) {
            Livewire::actingAs($user)->test(BlogPostEditor::class)->set('title', 'Bad')->set('content', $content)->call('save', 'draft')->assertHasErrors('content');
        }
        Http::assertNothingSent();
    }

    public function test_website_failures_show_a_clear_message_without_the_key(): void
    {
        $user = $this->connectedAdmin();
        Http::fake([self::API.'/posts?*' => Http::sequence()->push(['message' => self::KEY], 401)->push('', 302, ['Location' => 'https://elsewhere.example'])]);
        Livewire::actingAs($user)->test(BlogPosts::class)->assertSee('refused the API key')->assertDontSee(self::KEY)->call('$refresh')->assertSee('code 302');

        Http::fake([self::API.'/posts' => fn () => throw new ConnectionException('timeout')]);
        Livewire::actingAs($user)->test(BlogPostEditor::class)->set('title', 'Slow')->set('content', '<p>Text</p>')
            ->call('save', 'draft')->assertSee('Check the post list before trying again')->assertSet('title', 'Slow');
    }

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    private function samplePost(array $changes = []): array
    {
        return array_replace(['id' => 7, 'title' => 'Synthetic post', 'content' => '<p>Hello</p>', 'excerpt' => 'Short', 'status' => 'publish',
            'categories' => ['Offices'], 'tags' => ['facade'], 'link' => 'https://elitespaceinteriors.com/synthetic', 'date' => '2026-12-30T10:00:00', 'modified' => '2026-12-30T10:00:00'], $changes);
    }

    private function connectedAdmin(): User
    {
        $user = $this->admin();
        $this->actingAs($user);
        app(SettingsService::class)->set('blog.api_key', self::KEY);

        return $user;
    }

    private function admin(): User
    {
        $existing = User::query()->where('entra_object_id', '44444444-4444-4444-8444-444444444444')->first();
        if ($existing) {
            return $existing;
        }
        $user = $this->account('4');
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());

        return $user;
    }

    /** @param list<string> $permissions */
    private function userWith(array $permissions, string $digit = '5'): User
    {
        $user = $this->account($digit);
        $role = Role::query()->create(['slug' => 'blog-test-'.$digit, 'name' => 'Blog test '.$digit, 'description' => 'Synthetic role.', 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function account(string $digit): User
    {
        return User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => str_repeat($digit, 8).'-4444-4444-8444-444444444444']);
    }
}
