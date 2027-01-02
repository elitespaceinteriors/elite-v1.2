<?php

namespace App\Services;

use App\Models\MarketingApiLog;
use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use App\Models\MarketingSuppression;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Sends due messages, one recipient at a time per channel. Waiting times are stored in next_run_at,
 * so a pause, stop or restart takes effect before the next message.
 */
final class MarketingDispatcher
{
    /** Keeps email under Microsoft's 30 messages a minute, allowing for times stored in whole seconds. */
    private const EMAIL_GAP_SECONDS = 3;
    private const NEXT_FILE_SECONDS = 3;
    private const FAILURES_BEFORE_PAUSE = 5;
    /** Longer than any send can take. */
    private const STUCK_AFTER_MINUTES = 5;

    public function __construct(private readonly MarketingCampaignService $campaigns, private readonly ModuleConfigurationService $modules) {}

    /** Called by the scheduler every minute. */
    public function run(int $seconds = 50): void
    {
        Cache::put('marketing.scheduler_seen', now()->getTimestamp(), 3600);
        $end = now()->addSeconds($seconds);
        while (true) {
            foreach (array_keys(MarketingCampaign::CHANNELS) as $channel) {
                $this->sendNext($channel);
            }
            if (now()->gte($end) || ! $this->hasWorkBefore($end)) {
                return;
            }
            Sleep::for(500)->milliseconds();
        }
    }

    /** Sends at most one message on this channel. */
    public function sendNext(string $channel): void
    {
        // The lock outlasts the slowest send, so two overlapping runs never send on one channel together.
        $lock = Cache::lock('marketing-send-'.$channel, 120);
        if (! $lock->get()) {
            return;
        }
        try {
            $this->releaseStuck($channel);
            $claimed = $this->isOn() ? DB::transaction(fn (): ?MarketingRecipient => $this->claim($channel), 3) : null;
            if ($claimed === null) {
                return;
            }
            $campaign = $claimed->campaign->load('attachments');
            $client = $this->campaigns->client($channel);
            try {
                $result = $client->send($campaign, $claimed, $claimed->next_part);
            } catch (\Throwable $exception) {
                report($exception);
                $result = new MarketingSendResult('unknown', 'Something went wrong while sending, so the message may have been sent.');
            }
            DB::transaction(fn () => $this->record($claimed, $result, $client->parts($campaign)), 3);
        } finally {
            $lock->release();
        }
    }

    private function isOn(): bool
    {
        return $this->modules->catalog()['marketing']['is_enabled'];
    }

    private function hasWorkBefore(\DateTimeInterface $end): bool
    {
        return $this->isOn() && MarketingCampaign::query()
            ->where(fn ($query) => $query->where('status', 'running')->where(fn ($query) => $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', $end)))
            ->orWhere(fn ($query) => $query->where('status', 'queued')->where('scheduled_at', '<=', $end))->exists();
    }

    private function claim(string $channel): ?MarketingRecipient
    {
        $now = now();
        $campaign = MarketingCampaign::query()->where('channel', $channel)->where('status', 'running')->orderBy('id')->lockForUpdate()->first();
        if (! $campaign) {
            $campaign = MarketingCampaign::query()->where('channel', $channel)->where('status', 'queued')->where('scheduled_at', '<=', $now)
                ->orderBy('scheduled_at')->orderBy('id')->lockForUpdate()->first();
            $campaign?->update(['status' => 'running', 'started_at' => $campaign->started_at ?? $now]);
        }
        if (! $campaign || $campaign->next_run_at?->gt($now)) {
            return null;
        }

        // Finish a recipient whose first file was sent before starting another.
        while ($recipient = $campaign->recipients()->whereIn('status', ['sending', 'pending'])->whereNull('claimed_at')->orderByDesc('next_part')->orderBy('id')->first()) {
            if (! MarketingSuppression::query()->where('channel', $channel)->where('address', $recipient->address)->exists()) {
                $recipient->update(['status' => 'sending', 'claimed_at' => $now, 'attempt_id' => (string) Str::uuid(), 'attempts' => $recipient->attempts + 1]);

                return $recipient;
            }
            $recipient->update($recipient->next_part > 0
                ? ['status' => 'unknown', 'processed_at' => $now, 'error_message' => 'Opted out after part of the message was sent.']
                : ['status' => 'skipped', 'processed_at' => $now, 'error_message' => 'Opted out.']);
        }
        if ($campaign->recipients()->where('status', 'sending')->doesntExist()) {
            $onlyFailures = $campaign->recipients()->where('status', 'failed')->exists() && $campaign->recipients()->whereIn('status', ['sent', 'unknown'])->doesntExist();
            $campaign->update(['status' => $onlyFailures ? 'failed' : 'completed', 'completed_at' => $now, 'next_run_at' => null]);
        }

        return null;
    }

    private function record(MarketingRecipient $claimed, MarketingSendResult $result, int $parts): void
    {
        $campaign = MarketingCampaign::query()->lockForUpdate()->findOrFail($claimed->marketing_campaign_id);
        $recipient = MarketingRecipient::query()->lockForUpdate()->findOrFail($claimed->id);
        $this->log($campaign, $claimed, $result);
        if ($recipient->attempt_id !== $claimed->attempt_id) {
            return;
        }
        $part = $claimed->next_part;
        $stopped = $campaign->status === 'stopped';
        $done = fn (string $status, ?string $message = null) => $recipient->update(['status' => $status, 'claimed_at' => null, 'processed_at' => now(), 'error_message' => $message === null ? null : mb_substr($message, 0, 500)]);

        if ($result->status === 'accepted' && $part + 1 < $parts) {
            if ($stopped) {
                $done('unknown', 'Stopped after part of the message was sent.');
            } else {
                $recipient->update(['next_part' => $part + 1, 'claimed_at' => null]);
                $campaign->update(['next_run_at' => now()->addSeconds(self::NEXT_FILE_SECONDS)]);
            }

            return;
        }
        if (in_array($result->status, ['throttled', 'refused'], true)) {
            // Nothing was sent, so the same message waits its turn again.
            if ($stopped) {
                $part > 0 ? $done('unknown', 'Stopped after part of the message was sent.') : $done('skipped', 'Campaign stopped.');
            } else {
                $recipient->update(['status' => $part > 0 ? 'sending' : 'pending', 'claimed_at' => null]);
                $campaign->update(['next_run_at' => now()->addSeconds($result->retryAfter)]);
            }
            if ($result->status === 'refused') {
                $this->pause($campaign, $result->message);
            }

            return;
        }

        match (true) {
            $result->status === 'accepted' => $done('sent'),
            // Retrying would repeat the part that was already delivered, so a person decides.
            $part > 0 => $done('unknown', 'The message was sent, but file '.($part + 1).' was not: '.$result->message),
            $result->status === 'rejected' => $done('failed', $result->message),
            default => $done('unknown', $result->message),
        };
        if ($stopped) {
            return;
        }
        $campaign->update(['next_run_at' => now()->addSeconds($this->gap($campaign))]);
        $latest = $campaign->recipients()->whereNotNull('processed_at')->where('status', '!=', 'skipped')->orderByDesc('processed_at')->orderByDesc('id')->limit(self::FAILURES_BEFORE_PAUSE)->pluck('status');
        if ($latest->count() === self::FAILURES_BEFORE_PAUSE && $latest->doesntContain('sent')) {
            $this->pause($campaign, self::FAILURES_BEFORE_PAUSE.' messages in a row were not sent. Check the results before resuming. Last problem: '.$result->message);
        }
    }

    private function gap(MarketingCampaign $campaign): int
    {
        if ($campaign->channel === 'email') {
            return self::EMAIL_GAP_SECONDS;
        }
        $attempted = $campaign->recipients()->whereIn('status', ['sent', 'failed', 'unknown'])->count();
        $pause = $campaign->batch_size > 0 && $attempted % $campaign->batch_size === 0 ? $campaign->batch_minutes * 60 : 0;

        return max($pause, random_int($campaign->min_gap_seconds, max($campaign->min_gap_seconds, $campaign->max_gap_seconds)));
    }

    private function pause(MarketingCampaign $campaign, string $reason): void
    {
        if (in_array($campaign->status, ['queued', 'running'], true)) {
            $campaign->update(['status' => 'paused', 'pause_reason' => mb_substr($reason, 0, 300)]);
        }
    }

    /** If the server stopped during a send, nobody knows whether that message left. */
    private function releaseStuck(string $channel): void
    {
        MarketingRecipient::query()->where('status', 'sending')->where('claimed_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->whereIn('marketing_campaign_id', MarketingCampaign::query()->where('channel', $channel)->select('id'))
            ->update(['status' => 'unknown', 'claimed_at' => null, 'processed_at' => now(), 'error_message' => 'Sending was interrupted, so the message may have been sent.']);
    }

    private function log(MarketingCampaign $campaign, MarketingRecipient $recipient, MarketingSendResult $result): void
    {
        $files = $campaign->attachments->where('inline', false)->values();
        $message = $campaign->channel === 'email' ? MarketingMessage::subject($campaign, $recipient) : ($recipient->next_part === 0 ? MarketingMessage::text($campaign, $recipient) : '');
        MarketingApiLog::query()->create([
            'marketing_campaign_id' => $campaign->id, 'channel' => $campaign->channel, 'recipient' => $recipient->address,
            'message_excerpt' => mb_substr($message, 0, 200),
            'file_info' => mb_substr($campaign->channel === 'email' ? $files->pluck('name')->implode(', ') : (string) $files->get($recipient->next_part)?->name, 0, 255) ?: null,
            'http_code' => $result->httpCode, 'status' => $result->status, 'response' => $result->response !== '' ? $result->response : ($result->message ?: null),
        ]);
    }
}
