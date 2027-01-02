<?php

namespace Tests\Feature\Marketing;

use App\Models\ApplicationModule;
use App\Models\AuditEvent;
use App\Models\MarketingApiLog;
use App\Models\MarketingCampaign;
use App\Models\MarketingSuppression;
use App\Models\SystemSetting;
use App\Services\MarketingCampaignService;
use App\Services\MarketingDispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MarketingSendingTest extends MarketingTestCase
{
    public function test_whatsapp_sends_one_person_at_a_time_with_the_gap_and_finishes(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['message_status' => 'Success', 'echo' => 'synthetic-app-key'])]);
        $campaign = $this->started('whatsapp');

        $this->sendNext('whatsapp');
        $this->sendNext('whatsapp', 4);
        Http::assertSentCount(1);
        $this->sendNext('whatsapp', 1);
        Http::assertSentCount(2);
        $this->sendNext('whatsapp', 5);

        $this->assertSame('completed', $campaign->fresh()->status);
        $this->assertSame(['sent', 'sent'], $campaign->recipients()->pluck('status')->all());
        Http::assertSent(fn (Request $request): bool => $request->data() === ['appkey' => 'synthetic-app-key', 'authkey' => 'synthetic-auth-key', 'to' => '919000000001', 'message' => 'Dear Person 1']);
        $stored = MarketingApiLog::query()->get()->toJson().AuditEvent::query()->get()->toJson().SystemSetting::query()->get()->toJson();
        $this->assertStringNotContainsString('synthetic-app-key', $stored);
        $this->assertStringNotContainsString('synthetic-auth-key', $stored);
    }

    public function test_extra_files_follow_as_separate_messages_and_a_missing_file_is_never_resent(): void
    {
        $this->ready();
        $service = app(MarketingCampaignService::class);
        $campaign = $this->draft('whatsapp', 1);
        $first = $service->attach($campaign, UploadedFile::fake()->image('one.jpg'));
        $service->attach($campaign, UploadedFile::fake()->create('two.pdf', 10, 'application/pdf'));
        $service->start($campaign);
        Http::fake([self::WHATSAPP => Http::sequence()->push(['status' => true])->push(['error' => 'File refused'], 422)]);

        $this->sendNext('whatsapp');
        $this->sendNext('whatsapp');
        Http::assertSentCount(1);
        $this->sendNext('whatsapp', 3);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['file'] ?? '') === $first->url() && $request['message'] === 'Dear Person 1' && str_ends_with($first->url(), '.jpg'));
        $this->assertSame('unknown', $campaign->recipients()->value('status'));
    }

    public function test_the_whatsapp_address_always_includes_the_endpoint(): void
    {
        $previous = $_SERVER['WHATSAPP_API_URL'] ?? null;
        foreach (['' => 'https://api.webglit.com/api/create-message', 'https://api.webglit.com' => 'https://api.webglit.com/api/create-message',
            'https://api.webglit.com/' => 'https://api.webglit.com/api/create-message', 'https://other.example.test/v2/send' => 'https://other.example.test/v2/send'] as $set => $expected) {
            $_SERVER['WHATSAPP_API_URL'] = $set;
            $this->assertSame($expected, (require config_path('services.php'))['whatsapp']['url']);
        }
        if ($previous === null) unset($_SERVER['WHATSAPP_API_URL']); else $_SERVER['WHATSAPP_API_URL'] = $previous;
    }

    public function test_batch_pause_counts_failed_attempts(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::sequence()->push(['error' => 'No account'], 422)->whenEmpty(Http::response(['success' => true]))]);
        $campaign = $this->started('whatsapp', 3, ['batch_size' => 2, 'batch_minutes' => 10]);
        $this->sendNext('whatsapp');
        $this->sendNext('whatsapp', 5);
        $this->assertSame('Waiting', $campaign->fresh()->status_label);
        $this->assertTrue($campaign->fresh()->next_run_at->equalTo(now()->addMinutes(10)));
    }

    public function test_email_uses_graph_with_inline_images_files_and_an_unsubscribe_link(): void
    {
        $this->ready();
        $service = app(MarketingCampaignService::class);
        $campaign = $this->draft('email', 1);
        $image = $service->attach($campaign, UploadedFile::fake()->image('photo.png'), inline: true);
        $service->attach($campaign, UploadedFile::fake()->create('offer.pdf', 10, 'application/pdf'));
        $service->save($campaign, ['body' => '<p onclick="x()">Dear {{Name}}</p><script>bad()</script><img src="'.$image->url(absolute: false).'">']);
        $service->start($campaign);
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic-token', 'expires_in' => 3600]), self::GRAPH => Http::response('', 202)]);
        $this->sendNext('email');

        $token = $campaign->recipients()->value('token');
        Http::assertSent(function (Request $request) use ($token): bool {
            if (! str_contains($request->url(), 'sendMail')) return $request['scope'] === 'https://graph.microsoft.com/.default' && $request['grant_type'] === 'client_credentials';
            $message = $request['message'];

            return $request->hasHeader('Authorization', 'Bearer synthetic-token') && $message['subject'] === 'Hello Person 1' && count($message['toRecipients']) === 1
                && str_contains($message['body']['content'], 'src="cid:inline_img_1"') && str_contains($message['body']['content'], route('marketing.unsubscribe', $token))
                && ! str_contains($message['body']['content'], 'script') && ! str_contains($message['body']['content'], 'onclick')
                && collect($message['attachments'])->where('isInline', true)->pluck('contentId')->all() === ['inline_img_1'] && count($message['attachments']) === 2;
        });
        Http::assertSentCount(2);
        $this->assertSame('sent', $campaign->recipients()->value('status'));
    }

    public function test_throttling_waits_as_long_as_asked_and_then_sends_the_same_person_once(): void
    {
        $this->ready();
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic-token', 'expires_in' => 3600]), self::GRAPH => Http::sequence()->push('', 429, ['Retry-After' => '120'])->push('', 202)]);
        $campaign = $this->started('email', 1);
        $this->sendNext('email');
        $this->assertSame('pending', $campaign->recipients()->value('status'));
        $this->sendNext('email', 119);
        Http::assertSentCount(2);
        $this->sendNext('email', 1);
        $this->assertSame('sent', $campaign->recipients()->value('status'));
    }

    public function test_refused_credentials_pause_the_campaign_without_losing_the_person(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['error' => 'Unauthorized'], 401)]);
        $campaign = $this->started('whatsapp');
        $this->sendNext('whatsapp');
        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertSame(2, $campaign->recipients()->where('status', 'pending')->count());
    }

    public function test_no_answer_needs_review_and_is_left_out_of_the_retry(): void
    {
        $this->ready();
        $service = app(MarketingCampaignService::class);
        $calls = 0;
        Http::fake([self::WHATSAPP => function () use (&$calls) {
            return match (++$calls) { 1 => throw new ConnectionException('timed out'), 2 => Http::response(['error' => 'Invalid number'], 422), default => Http::response(['success' => true]) };
        }]);
        $campaign = $this->started('whatsapp', 3);
        for ($i = 0; $i < 4; $i++) $this->sendNext('whatsapp', 5);
        $this->assertSame(['unknown', 'failed', 'sent'], $campaign->recipients()->orderBy('id')->pluck('status')->all());

        $child = $service->retryFailed($campaign);
        $this->assertSame(['919000000002'], $child->recipients()->pluck('address')->all());
        $this->assertSame($campaign->id, $child->parent_id);
        $this->expectException(ValidationException::class);
        $service->retryFailed($campaign);
    }

    public function test_five_problems_in_a_row_pause_the_campaign(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response('<html>Down</html>', 502)]);
        $campaign = $this->started('whatsapp', 7);
        for ($i = 0; $i < 7; $i++) $this->sendNext('whatsapp', 5);
        Http::assertSentCount(5);
        $this->assertSame('paused', $campaign->fresh()->status);
    }

    public function test_an_interrupted_send_is_reviewed_not_repeated(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['success' => true])]);
        $campaign = $this->started('whatsapp', 1);
        $campaign->update(['status' => 'running']);
        $campaign->recipients()->update(['status' => 'sending', 'claimed_at' => now(), 'attempt_id' => fake()->uuid()]);
        $this->sendNext('whatsapp', 60);
        $this->assertSame('sending', $campaign->recipients()->value('status'));
        $this->sendNext('whatsapp', 300);
        $this->assertSame('unknown', $campaign->recipients()->value('status'));
        $this->assertSame('completed', $campaign->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_pause_resume_stop_and_switching_the_module_off_are_respected(): void
    {
        $this->ready();
        $service = app(MarketingCampaignService::class);
        Http::fake([self::WHATSAPP => Http::response(['success' => true])]);
        $campaign = $this->started('whatsapp', 3);
        $service->pause($campaign);
        $this->sendNext('whatsapp');
        Http::assertNothingSent();
        $service->resume($campaign);
        ApplicationModule::query()->where('module_key', 'marketing')->update(['is_enabled' => false]);
        $this->sendNext('whatsapp');
        Http::assertNothingSent();
        ApplicationModule::query()->where('module_key', 'marketing')->update(['is_enabled' => true]);
        $this->sendNext('whatsapp');
        $service->stop($campaign);
        $this->sendNext('whatsapp', 60);
        Http::assertSentCount(1);
        $this->assertSame(['sent', 'skipped', 'skipped'], $campaign->recipients()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_stop_during_the_send_keeps_the_real_result(): void
    {
        $this->ready();
        $campaign = $this->started('whatsapp', 2);
        Http::fake([self::WHATSAPP => function () use ($campaign) {
            app(MarketingCampaignService::class)->stop($campaign);

            return Http::response(['success' => true]);
        }]);
        $this->sendNext('whatsapp');
        $this->assertSame(['sent', 'skipped'], $campaign->recipients()->orderBy('id')->pluck('status')->all());
        $this->assertSame('stopped', $campaign->fresh()->status);
    }

    public function test_second_campaign_waits_for_the_channel_but_not_for_the_other_channel(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['success' => true]), self::TOKEN => Http::response(['access_token' => 't', 'expires_in' => 3600]), self::GRAPH => Http::response('', 202)]);
        $first = $this->started('whatsapp');
        $second = $this->started('whatsapp');
        $email = $this->started('email', 1);
        $later = app(MarketingCampaignService::class)->start($this->draft('email', 1), now()->addHour());
        app(MarketingDispatcher::class)->run(0);
        $this->assertSame(['running', 'queued', 'running', 'Scheduled'], [$first->fresh()->status, $second->fresh()->status, $email->fresh()->status, $later->fresh()->status_label]);
    }

    public function test_opting_out_after_the_start_still_counts(): void
    {
        $this->ready();
        Http::fake([self::WHATSAPP => Http::response(['success' => true])]);
        $campaign = $this->started('whatsapp');
        MarketingSuppression::query()->create(['channel' => 'whatsapp', 'address' => '919000000001', 'reason' => 'Synthetic']);
        $this->sendNext('whatsapp');
        $this->assertSame(['skipped', 'sent'], $campaign->recipients()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_draft_with_problems_cannot_start(): void
    {
        $this->ready();
        $campaign = $this->draft('whatsapp', 2, ['body' => 'Hi {{Unknown column}}']);
        try {
            app(MarketingCampaignService::class)->start($campaign);
            $this->fail('The campaign started.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Unknown column', $exception->getMessage());
        }
        $this->assertSame(0, $campaign->recipients()->count());
        $this->assertSame(0, MarketingCampaign::query()->where('status', 'queued')->count());
        $this->travel(6)->minutes();
        $this->assertStringContainsString('Background sending', implode(' ', app(MarketingCampaignService::class)->problems($campaign)));
    }

    public function test_the_scheduler_runs_backups_and_campaigns(): void
    {
        $names = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->pluck('description');
        $this->assertTrue($names->contains('elite-backup-schedules') && $names->contains('elite-marketing'));
        \Illuminate\Support\Facades\Cache::forget('marketing.scheduler_seen');
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertTrue(MarketingCampaignService::schedulerIsRunning());
    }
}
