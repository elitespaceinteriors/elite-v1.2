<?php

namespace Tests\Feature\Resources;

use App\Livewire\ResourceLibrary;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ResourceLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_resource_upload_is_stored_on_private_disk_and_audited(): void
    {
        Storage::fake('local');
        $user = $this->adminUser();
        $file = UploadedFile::fake()->create('specification.txt', 2, 'text/plain');

        Livewire::actingAs($user)->test(ResourceLibrary::class)
            ->set('name', 'Synthetic partition specification')
            ->set('category', 'Specifications')
            ->set('description', 'Synthetic test document.')
            ->set('upload', $file)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Resource saved.');

        $this->assertDatabaseHas('resource_documents', ['name' => 'Synthetic partition specification', 'is_active' => true]);
        $resource = \App\Models\ResourceDocument::query()->firstOrFail();
        Storage::disk('local')->assertExists($resource->file_path);
        $this->assertDatabaseHas('audit_events', ['action' => 'resources.created', 'subject_id' => (string) $resource->id]);
    }

    public function test_resource_administration_requires_server_side_permission(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => '33333333-3333-4333-8333-333333333333',
        ]);

        Livewire::actingAs($user)->test(ResourceLibrary::class)->call('newResource')->assertForbidden();
    }

    public function test_external_resources_accept_only_http_or_https_urls(): void
    {
        $user = $this->adminUser();

        Livewire::actingAs($user)->test(ResourceLibrary::class)
            ->set('name', 'Reference link')
            ->set('category', 'Reference')
            ->set('externalUrl', 'javascript:alert(1)')
            ->call('save')
            ->assertHasErrors('externalUrl');

        $this->assertDatabaseCount('resource_documents', 0);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => '44444444-4444-4444-8444-444444444444',
        ]);
        $role = Role::query()->where('is_super_admin', true)->firstOrFail();
        $user->roles()->attach($role);

        return $user;
    }
}
