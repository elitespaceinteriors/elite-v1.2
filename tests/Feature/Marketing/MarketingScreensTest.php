<?php

namespace Tests\Feature\Marketing;

use App\Livewire\MarketingCampaignBuilder;
use App\Livewire\MarketingCampaignDetails;
use App\Livewire\MarketingContactList;
use App\Livewire\MarketingContactLists;
use App\Livewire\MarketingDashboard;
use App\Livewire\MarketingLogs;
use App\Livewire\MarketingSettings;
use App\Models\ApplicationModule;
use App\Models\MarketingApiLog;
use App\Models\MarketingCampaign;
use App\Models\MarketingList;
use App\Models\MarketingSuppression;
use App\Models\Permission;
use App\Models\SystemSetting;
use App\Services\MarketingCampaignService;
use App\Services\MarketingMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class MarketingScreensTest extends MarketingTestCase
{
    private const PAGES = ['/marketing' => 'marketing.view', '/marketing/lists' => 'marketing.contacts.view', '/marketing/opt-outs' => 'marketing.contacts.view', '/marketing/logs' => 'marketing.logs.view', '/marketing/settings' => 'marketing.settings.manage'];

    public function test_module_starts_off_and_is_hidden_and_blocked(): void
    {
        $user = $this->ready();
        $open = Livewire::test(MarketingDashboard::class)->assertOk();
        ApplicationModule::query()->where('module_key', 'marketing')->update(['is_enabled' => false]);
        $this->app->forgetScopedInstances(); // Module state is remembered for one request only.
        foreach (array_keys(self::PAGES) as $page) $this->actingAs($user)->get($page)->assertNotFound();
        $this->get('/dashboard')->assertOk()->assertDontSee('Elite Marketing');
        $this->app->forgetScopedInstances();
        $open->call('clearFinished')->assertNotFound();
    }

    public function test_migration_registers_the_module_as_off(): void
    {
        $this->assertFalse(ApplicationModule::query()->findOrFail('marketing')->is_enabled);
    }

    public function test_each_page_needs_its_own_permission_and_a_user_denial_wins(): void
    {
        $admin = $this->ready();
        foreach (self::PAGES as $page => $permission) {
            $this->actingAs($this->userWith([$permission]))->get($page)->assertOk()->assertSee('Elite Marketing');
            $this->actingAs($this->userWith(array_values(array_diff(self::PAGES, [$permission]))))->get($page)->assertForbidden();
        }
        $admin->permissionOverrides()->create(['permission_id' => Permission::query()->where('key', 'marketing.view')->value('id'), 'decision' => 'deny', 'reason' => 'Synthetic', 'changed_by' => $admin->id]);
        $this->app->forgetScopedInstances();
        $this->actingAs($admin->fresh())->get('/marketing')->assertForbidden();
    }

    public function test_writers_cannot_send_and_viewers_cannot_export(): void
    {
        $this->ready();
        $campaign = $this->draft('whatsapp');
        $writer = $this->userWith(['marketing.view', 'marketing.campaigns.edit', 'marketing.contacts.view']);
        Livewire::actingAs($writer)->test(MarketingCampaignBuilder::class, ['campaign' => $campaign->id])->assertDontSee('Review and send')->call('start')->assertForbidden();
        Livewire::actingAs($writer)->test(MarketingContactList::class, ['list' => $campaign->marketing_list_id])->call('export')->assertForbidden();
        Livewire::actingAs($writer)->test(MarketingContactList::class, ['list' => $campaign->marketing_list_id])->call('edit')->assertForbidden();
        $this->assertSame('draft', $campaign->fresh()->status);
    }

    public function test_import_checks_numbers_addresses_and_repeats(): void
    {
        $this->ready();
        Livewire::test(MarketingContactLists::class)->set('name', 'Expo')->set('channel', 'combined')->set('consentSource', 'Expo form 2026')->call('create')->assertHasNoErrors()->assertRedirect();
        $list = MarketingList::query()->firstOrFail();
        $csv = "Name,Mobile,Email,City\nAsha,98765 43210,ASHA@example.test,Pune\nRavi,+44 7700 900123,,London\nAgain,9876543210,other@example.test,\nBad,12,,\nLost,9.19877E+11,,\nNone,,,Delhi\nMail,,not-an-email,\n";
        $page = Livewire::test(MarketingContactList::class, ['list' => $list->id])->set('upload', UploadedFile::fake()->createWithContent('people.csv', $csv))
            ->assertSet('phoneColumn', 'Mobile')->assertSet('emailColumn', 'Email')->call('import')->assertHasNoErrors()->assertSee('2 added. 5 rows were not added.');
        $this->assertSame(['919876543210', '447700900123'], $list->contacts()->orderBy('id')->pluck('phone')->all());
        $this->assertSame('asha@example.test', $list->contacts()->orderBy('id')->value('email'));
        $this->assertSame([4, 5, 6, 7, 8], array_column($list->fresh()->import_errors, 'row'));
        $page->set('search', 'London')->assertSee('447700900123')->assertDontSee('919876543210')->call('export')->assertFileDownloaded('contacts-'.$list->id.'.csv');
        $page->call('edit')->set('phone', '9876543210')->call('saveContact')->assertHasErrors('phone');
    }

    public function test_builder_maps_tags_previews_and_starts(): void
    {
        $this->ready();
        $campaign = $this->draft('whatsapp', 2);
        Livewire::test(MarketingCampaignBuilder::class, ['campaign' => $campaign->id])
            ->assertSee('Dear Person 1')
            ->set('content', 'Hi {{NAME}} from {{Town}}')->call('review')->assertSet('confirming', false)->assertSee('Choose a list column for: Town')
            ->set('columns.1', 'City')->assertSee('Hi Person 1 from Pune')->call('review')->assertSet('confirming', true)->assertSee('Send to 2 people?')
            ->call('start')->assertRedirect(route('marketing.campaigns.show', $campaign->id));
        $this->assertSame('queued', $campaign->fresh()->status);
        $this->assertSame(['name' => 'Name', 'town' => 'City'], $campaign->fresh()->mappings);
        $this->get(route('marketing.campaigns.edit', $campaign->id))->assertRedirect(route('marketing.campaigns.show', $campaign->id));
        Livewire::test(MarketingCampaignDetails::class, ['campaign' => $campaign->id])->assertSee('919000000001')->call('stop', $campaign->id)->assertSee('Campaign stopped.');
    }

    public function test_builder_refuses_unsafe_and_oversized_files(): void
    {
        $this->ready();
        $campaign = $this->draft('email');
        Livewire::test(MarketingCampaignBuilder::class, ['campaign' => $campaign->id])
            ->set('upload', UploadedFile::fake()->createWithContent('page.html', '<script>1</script>'))->assertHasErrors('upload')
            ->set('upload', UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf'))->assertHasErrors('upload')
            ->set('image', UploadedFile::fake()->image('ok.png'))->call('addImage')->assertHasNoErrors()->assertSee('ok.png');
        $this->assertSame(1, $campaign->attachments()->count());
        $this->assertCount(1, \Illuminate\Support\Facades\Storage::disk('local')->allFiles('marketing'));
    }

    public function test_email_cleaning_and_merging_cannot_add_code(): void
    {
        $clean = MarketingMessage::clean('<p style="x">A &amp; B<b>c</b></p><a href="javascript:x">l</a><a href="https://a.test/?a=1&amp;b=2">k</a><img src="data:x" onerror="y"><iframe src="z"></iframe><center>in</center><!-- c --><font color="#ff0000">r</font>');
        $this->assertSame('<p>A &amp; B<b>c</b></p><a>l</a><a href="https://a.test/?a=1&amp;b=2">k</a><img>in<font color="#ff0000">r</font>', $clean);
        $this->ready();
        $campaign = $this->draft('email', 1);
        $recipient = new \App\Models\MarketingRecipient(['fields' => ['Name' => "<script>x</script>\nBcc: a"], 'token' => str_repeat('a', 40)]);
        $this->assertStringNotContainsString('<script>', MarketingMessage::html($campaign, $recipient));
        $this->assertStringNotContainsString("\n", MarketingMessage::subject($campaign, $recipient));
        $this->assertSame(['Full Name'], MarketingMessage::tags('{{ Full&nbsp;Name }} {{full name}} {{Unsubscribe link}} {City}'));
    }

    public function test_files_are_public_only_while_whatsapp_needs_them(): void
    {
        $this->ready();
        $service = app(MarketingCampaignService::class);
        $campaign = $this->draft('whatsapp', 1);
        $url = $service->attach($campaign, UploadedFile::fake()->image('one.jpg'))->url();
        $this->get($url)->assertOk();
        auth()->logout();
        $this->get($url)->assertNotFound();
        $campaign->fresh()->update(['status' => 'running']);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $campaign->fresh()->update(['status' => 'completed', 'completed_at' => now()]);
        $this->travel(8)->days();
        $this->get($url)->assertNotFound();
    }

    public function test_anyone_with_the_link_can_opt_out_even_when_the_module_is_off(): void
    {
        $this->ready();
        $url = route('marketing.unsubscribe', $this->started('email', 1)->recipients()->value('token'));
        ApplicationModule::query()->where('module_key', 'marketing')->update(['is_enabled' => false]);
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('Stop these emails?');
        $this->assertSame(0, MarketingSuppression::query()->count());
        $this->post($url)->assertRedirect($url);
        $this->post($url);
        $this->get($url)->assertSee('unsubscribed');
        $this->assertSame(['person1@example.test'], MarketingSuppression::query()->pluck('address')->all());
    }

    public function test_settings_keep_secrets_hidden_and_tests_report_clearly(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['error' => 'Device offline'], 422), self::TOKEN => Http::response(['error' => 'invalid_client'], 401)]);
        Livewire::test(MarketingSettings::class)->assertDontSee('synthetic-app-key')
            ->set('form.min_gap_seconds', 40)->call('save')->assertHasErrors('form.max_gap_seconds')
            ->set('form.max_gap_seconds', 50)->set('form.whatsapp_app_key', 'newer-synthetic-key')->call('save')->assertHasNoErrors()->assertSet('form.whatsapp_app_key', '')
            ->set('testPhone', '9000000001')->call('sendTestWhatsApp')->assertSee('Device offline')->call('checkMicrosoft')->assertSee('Microsoft refused the sign-in details');
        $this->assertStringNotContainsString('newer-synthetic-key', SystemSetting::query()->get()->toJson());
        Livewire::actingAs($this->userWith(['administration.system.manage']))->test(MarketingSettings::class)->assertForbidden();
    }

    public function test_logs_filter_export_and_clear(): void
    {
        $this->ready();
        foreach ([['accepted', 200, 1], ['rejected', 422, 100]] as [$status, $code, $days]) {
            MarketingApiLog::query()->create(['channel' => 'email', 'recipient' => $status.'@example.test', 'status' => $status, 'http_code' => $code])->forceFill(['created_at' => now()->subDays($days)])->save();
        }
        Livewire::test(MarketingLogs::class)->set('code', '422')->assertSee('rejected@example.test')->assertDontSee('accepted@example.test')
            ->call('export')->assertFileDownloaded('marketing-logs.csv')->call('clearFilters')->set('clearDays', 90)->call('clearOld')->assertSee('1 old log entries deleted.');
        $this->assertSame(['accepted'], MarketingApiLog::query()->pluck('status')->all());
    }

    public function test_dashboard_creates_drafts_and_lists_campaigns(): void
    {
        $this->ready();
        $list = $this->contactList();
        Livewire::test(MarketingDashboard::class)->set('creating', true)->set('newName', 'Launch')->set('newChannel', 'email')->set('newList', $list->id)->call('create')->assertHasNoErrors()->assertRedirect();
        Livewire::test(MarketingDashboard::class)->assertSee('Launch')->set('status', 'running')->assertDontSee('Launch');
        $this->assertSame('email', MarketingCampaign::query()->value('channel'));
    }
}
