<?php

namespace Tests\Feature\Administration;

use App\Livewire\ModuleManager;
use App\Models\ApplicationModule;
use App\Models\Role;
use App\Models\User;
use App\Services\ModuleConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class ModuleManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_modules_screen_requires_administration_permission(): void
    {
        $this->get('/admin/modules')->assertRedirect('/login');
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => fake()->uuid(), 'entra_object_id' => fake()->uuid()]);
        $this->actingAs($user)->get('/admin/modules')->assertForbidden();
    }

    public function test_super_administrator_can_add_validated_custom_form_fields(): void
    {
        $this->seed();
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => fake()->uuid(), 'entra_object_id' => fake()->uuid()]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());

        Livewire::actingAs($user)->test(ModuleManager::class)
            ->call('selectModule', 'mboq_items')
            ->set('newFieldLabel', 'Manufacturer Reference')
            ->set('newFieldType', 'text')
            ->call('addField')
            ->call('save')
            ->assertDispatched('application-toast');

        $field = app(ModuleConfigurationService::class)->fields('mboq_items');
        $this->assertCount(1, $field);
        $this->assertSame('Manufacturer Reference', array_values($field)[0]['label']);
        $this->assertDatabaseHas('audit_events', ['action' => 'application_module.updated', 'actor_id' => $user->id]);
    }

    public function test_custom_field_values_are_validated_and_disabled_modules_are_blocked(): void
    {
        $this->seed();
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => fake()->uuid(), 'entra_object_id' => fake()->uuid()]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        $this->actingAs($user);
        app(ModuleConfigurationService::class)->update('clients', [
            'label' => 'Clients', 'description' => 'Client records', 'is_enabled' => false,
            'field_settings' => [],
            'custom_fields' => [['id' => 'a1b2c3d4e5f6', 'label' => 'Onboarding date', 'type' => 'date', 'required' => true, 'options' => []]],
        ]);

        $this->get('/clients')->assertNotFound();
        $this->assertSame(
            ['a1b2c3d4e5f6' => '2026-12-05'],
            app(ModuleConfigurationService::class)->validatedValues('clients', ['a1b2c3d4e5f6' => '2026-12-05']),
        );
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(ModuleConfigurationService::class)->validatedValues('clients', ['a1b2c3d4e5f6' => 'not-a-date']);
    }
}
