<?php

namespace Tests\Feature\Marketing;

use App\Models\ApplicationModule;
use App\Models\MarketingCampaign;
use App\Models\MarketingContact;
use App\Models\MarketingList;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\MarketingCampaignService;
use App\Services\MarketingDispatcher;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

abstract class MarketingTestCase extends TestCase
{
    use RefreshDatabase;

    protected const WHATSAPP = 'https://whatsapp.example.test/api/create-message';
    protected const GRAPH = 'https://graph.microsoft.com/v1.0/users/greetings%40elitespaceinteriors.com/sendMail';
    protected const TOKEN = 'https://login.microsoftonline.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        Storage::fake('local');
        Sleep::fake();
        $this->freezeSecond();
        config(['services.whatsapp.url' => self::WHATSAPP]);
    }

    protected function ready(): User
    {
        ApplicationModule::query()->where('module_key', 'marketing')->update(['is_enabled' => true]);
        $user = $this->account();
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        $this->actingAs($user);
        $settings = app(SettingsService::class);
        foreach (['whatsapp_app_key' => 'synthetic-app-key', 'whatsapp_auth_key' => 'synthetic-auth-key', 'graph_client_secret' => 'synthetic-secret',
            'graph_tenant_id' => '11111111-1111-4111-8111-111111111111', 'graph_client_id' => '22222222-2222-4222-8222-222222222222'] as $key => $value) {
            $settings->set('marketing.'.$key, $value);
        }
        Cache::put('marketing.scheduler_seen', now()->getTimestamp(), 3600);

        return $user;
    }

    /** @param list<string> $permissions */
    protected function userWith(array $permissions): User
    {
        $user = $this->account();
        $role = Role::query()->create(['slug' => 'marketing-'.$user->id, 'name' => 'Marketing '.$user->id, 'description' => 'Synthetic role.', 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::query()->whereIn('key', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function account(): User
    {
        return User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
    }

    protected function contactList(int $people = 2): MarketingList
    {
        $list = MarketingList::query()->create(['name' => 'Synthetic list', 'channel' => 'combined', 'consent_source' => 'Synthetic form', 'columns' => ['Name', 'City']]);
        for ($i = 1; $i <= $people; $i++) {
            MarketingContact::query()->create(['marketing_list_id' => $list->id, 'phone' => '91900000000'.$i, 'email' => "person{$i}@example.test", 'fields' => ['Name' => "Person {$i}", 'City' => 'Pune']]);
        }

        return $list;
    }

    /** @param array<string, mixed> $values */
    protected function draft(string $channel, int $people = 2, array $values = []): MarketingCampaign
    {
        $service = app(MarketingCampaignService::class);
        $campaign = $service->create('Synthetic campaign', $channel, $this->contactList($people)->id);

        return $service->save($campaign, $values + ['subject' => 'Hello {{name}}', 'body' => $channel === 'email' ? '<p>Dear {{Name}}</p>' : 'Dear {{ NAME }}', 'min_gap_seconds' => 5, 'max_gap_seconds' => 5]);
    }

    protected function started(string $channel, int $people = 2, array $values = []): MarketingCampaign
    {
        return app(MarketingCampaignService::class)->start($this->draft($channel, $people, $values));
    }

    protected function sendNext(string $channel, int $advance = 0): void
    {
        $this->travel($advance)->seconds();
        app(MarketingDispatcher::class)->sendNext($channel);
    }
}
