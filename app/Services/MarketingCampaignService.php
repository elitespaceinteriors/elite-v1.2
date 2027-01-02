<?php

namespace App\Services;

use App\Models\MarketingAttachment;
use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use App\Models\MarketingSuppression;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Everything a person can do to a campaign. Sending itself is in MarketingDispatcher. */
final class MarketingCampaignService
{
    /** Graph accepts requests of about 4 MB, and files grow by a third when encoded. */
    public const EMAIL_FILES_LIMIT = 2_621_440;
    public const FILE_TYPES = ['whatsapp' => 'jpg,jpeg,png,webp,pdf,docx,xlsx,csv,txt', 'email' => 'jpg,jpeg,png,pdf,docx,xlsx,csv,txt'];

    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    public function create(string $name, string $channel, ?int $listId): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.edit');
        $campaign = MarketingCampaign::query()->create([
            'name' => $name, 'channel' => $channel, 'marketing_list_id' => $listId, 'created_by' => auth()->id(),
            'min_gap_seconds' => $this->settings->get('marketing.min_gap_seconds'), 'max_gap_seconds' => $this->settings->get('marketing.max_gap_seconds'),
            'batch_size' => $this->settings->get('marketing.batch_size'), 'batch_minutes' => $this->settings->get('marketing.batch_minutes'),
        ]);
        $this->audit->record('marketing.campaign_created', $campaign, [], ['name' => $name, 'channel' => $channel]);

        return $campaign;
    }

    /** @param array<string, mixed> $values */
    public function save(MarketingCampaign $campaign, array $values): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.edit');

        return $this->change($campaign, ['draft'], function (MarketingCampaign $campaign) use ($values): void {
            if ($campaign->channel === 'email') {
                $values['body'] = MarketingMessage::clean((string) ($values['body'] ?? ''));
            }
            $campaign->fill($values);
            $tags = MarketingMessage::tags((string) $campaign->subject, (string) $campaign->body);
            $campaign->mappings = MarketingMessage::map($tags, $campaign->list?->columns ?? [], $campaign->mappings ?? []);
            $campaign->save();
        });
    }

    public function attach(MarketingCampaign $campaign, UploadedFile $file, bool $inline = false): MarketingAttachment
    {
        Gate::authorize('marketing.campaigns.edit');
        $extension = mb_strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('marketing/'.$campaign->id, Str::random(40).'.'.$extension, 'local');
        if (! $path) {
            throw ValidationException::withMessages(['upload' => 'The file could not be saved.']);
        }
        try {
            $attachment = null;
            $this->change($campaign, ['draft'], function (MarketingCampaign $campaign) use ($file, $inline, $path, &$attachment): void {
                if ($campaign->channel === 'email' && $campaign->attachments()->sum('size') + $file->getSize() > self::EMAIL_FILES_LIMIT) {
                    throw ValidationException::withMessages(['upload' => 'Files and images in one email can total 2.5 MB at most.']);
                }
                if ($campaign->attachments()->count() >= 10) {
                    throw ValidationException::withMessages(['upload' => 'A campaign can have 10 files at most.']);
                }
                $attachment = $campaign->attachments()->create([
                    'token' => Str::random(40), 'path' => $path, 'mime' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(), 'inline' => $inline,
                    'name' => $this->fileName($file->getClientOriginalName()),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return $attachment;
    }

    public function detach(MarketingCampaign $campaign, int $attachmentId): void
    {
        Gate::authorize('marketing.campaigns.edit');
        $attachment = $campaign->attachments()->findOrFail($attachmentId);
        $this->change($campaign, ['draft'], fn () => $attachment->delete());
        $this->deleteUnusedFile($attachment->path);
    }

    /** @return list<string> What still stops this draft from being sent. */
    public function problems(MarketingCampaign $campaign): array
    {
        $list = $campaign->list;
        $tags = MarketingMessage::tags((string) $campaign->subject, (string) $campaign->body);
        $mappings = MarketingMessage::map($tags, $list?->columns ?? [], $campaign->mappings ?? []);
        $unmapped = array_filter($tags, fn (string $tag): bool => $mappings[mb_strtolower($tag)] === '');
        $empty = trim(html_entity_decode(strip_tags((string) $campaign->body, '<img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\u{00A0}") === '';

        return array_values(array_filter([
            $list === null ? 'Choose a contact list.' : null,
            $list && ! $list->serves($campaign->channel) ? 'This list is not for '.MarketingCampaign::CHANNELS[$campaign->channel].'.' : null,
            $list && $this->audience($campaign)->doesntExist() ? 'No one in this list can receive it.' : null,
            $campaign->channel === 'email' && blank($campaign->subject) ? 'Add a subject.' : null,
            $empty ? 'Write a message.' : null,
            $campaign->channel === 'whatsapp' && mb_strlen((string) $campaign->body) > 4000 ? 'Keep the message under 4,000 characters.' : null,
            $unmapped ? 'Choose a list column for: '.implode(', ', $unmapped).'.' : null,
            $campaign->max_gap_seconds < $campaign->min_gap_seconds ? 'The longest gap must not be shorter than the shortest gap.' : null,
            ...$this->sendingProblems($campaign->channel),
        ]));
    }

    /** @return list<string> Reasons the channel cannot send at all right now. */
    public function sendingProblems(string $channel): array
    {
        return array_values(array_filter([
            $this->client($channel)->isConfigured() ? null : MarketingCampaign::CHANNELS[$channel].' is not connected yet. Ask an administrator to open Marketing settings.',
            self::schedulerIsRunning() ? null : 'Background sending is not running on this server. Ask an administrator to check the cron job.',
        ]));
    }

    public static function schedulerIsRunning(): bool
    {
        return (int) Cache::get('marketing.scheduler_seen', 0) > now()->subMinutes(5)->getTimestamp();
    }

    public function client(string $channel): WhatsAppClient|GraphMailClient
    {
        return app($channel === 'email' ? GraphMailClient::class : WhatsAppClient::class);
    }

    /** Contacts of the chosen list who have an address for this channel and have not opted out. */
    public function audience(MarketingCampaign $campaign): \Illuminate\Database\Eloquent\Builder
    {
        $column = $campaign->channel === 'email' ? 'email' : 'phone';

        return \App\Models\MarketingContact::query()->where('marketing_list_id', $campaign->marketing_list_id)->whereNotNull($column)
            ->whereNotIn($column, MarketingSuppression::query()->where('channel', $campaign->channel)->select('address'));
    }

    /** Copies the recipients, so later changes to the list do not change who gets this campaign. */
    public function start(MarketingCampaign $campaign, ?Carbon $at = null): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.send');

        return $this->change($campaign, ['draft'], function (MarketingCampaign $campaign) use ($at): void {
            $problems = $this->problems($campaign);
            if ($problems !== []) {
                throw ValidationException::withMessages(['campaign' => $problems]);
            }
            $column = $campaign->channel === 'email' ? 'email' : 'phone';
            $this->audience($campaign)->chunkById(500, function ($contacts) use ($campaign, $column): void {
                $this->addRecipients($campaign, $contacts->map(fn ($contact): array => ['marketing_contact_id' => $contact->id, 'address' => $contact->{$column}, 'fields' => $contact->fields])->all());
            });
            $this->queue($campaign, $at);
        });
    }

    /** A new campaign with only the people whose message was definitely not accepted. */
    public function retryFailed(MarketingCampaign $campaign): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.send');
        $problems = $this->sendingProblems($campaign->channel);
        if ($problems !== []) {
            throw ValidationException::withMessages(['campaign' => $problems]);
        }

        return DB::transaction(function () use ($campaign): MarketingCampaign {
            // The lock and the child check stop a double click from sending twice.
            $campaign = MarketingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($campaign->status, ['completed', 'stopped', 'failed'], true) || MarketingCampaign::query()->where('parent_id', $campaign->id)->exists()) {
                throw ValidationException::withMessages(['campaign' => 'These failed messages have already been retried, or the campaign is still going.']);
            }
            $failed = $campaign->recipients()->where('status', 'failed')
                ->whereNotIn('address', MarketingSuppression::query()->where('channel', $campaign->channel)->select('address'));
            if ($failed->doesntExist()) {
                throw ValidationException::withMessages(['campaign' => 'There are no failed messages to retry.']);
            }
            $child = $campaign->replicate(['status', 'pause_reason', 'scheduled_at', 'next_run_at', 'started_at', 'completed_at', 'hidden_at', 'started_by']);
            $child->fill(['name' => mb_substr('Retry: '.$campaign->name, 0, 150), 'parent_id' => $campaign->id, 'created_by' => auth()->id()])->save();
            foreach ($campaign->attachments as $file) {
                $child->attachments()->create(['token' => Str::random(40)] + $file->only(['path', 'name', 'mime', 'size', 'inline']));
                $child->body = str_replace($file->token, $child->attachments()->latest('id')->value('token'), (string) $child->body);
            }
            $failed->chunkById(500, fn ($rows) => $this->addRecipients($child, $rows->map->only(['marketing_contact_id', 'address', 'fields'])->all()));
            $this->queue($child, null);

            return $child;
        });
    }

    public function pause(MarketingCampaign $campaign): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.send');

        return $this->change($campaign, ['queued', 'running'], fn (MarketingCampaign $campaign) => $campaign->update(['status' => 'paused', 'pause_reason' => 'Paused by '.auth()->user()->name.'.']), 'paused');
    }

    /** Goes back into the queue, because another campaign may be using the channel now. */
    public function resume(MarketingCampaign $campaign): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.send');

        return $this->change($campaign, ['paused'], fn (MarketingCampaign $campaign) => $campaign->update(['status' => 'queued', 'pause_reason' => null]), 'resumed');
    }

    public function stop(MarketingCampaign $campaign): MarketingCampaign
    {
        Gate::authorize('marketing.campaigns.send');

        return $this->change($campaign, ['queued', 'running', 'paused'], function (MarketingCampaign $campaign): void {
            $now = now();
            $campaign->recipients()->where('status', 'pending')->update(['status' => 'skipped', 'processed_at' => $now, 'error_message' => 'Campaign stopped.']);
            $campaign->recipients()->where('status', 'sending')->whereNull('claimed_at')
                ->update(['status' => 'unknown', 'processed_at' => $now, 'error_message' => 'Stopped after part of the message was sent.']);
            $campaign->update(['status' => 'stopped', 'pause_reason' => null, 'next_run_at' => null, 'completed_at' => $now]);
        }, 'stopped');
    }

    public function hide(MarketingCampaign $campaign): void
    {
        Gate::authorize('marketing.campaigns.edit');
        $this->change($campaign, ['completed', 'stopped', 'failed'], fn (MarketingCampaign $campaign) => $campaign->update(['hidden_at' => now()]), 'cleared');
    }

    public function deleteDraft(MarketingCampaign $campaign): void
    {
        Gate::authorize('marketing.campaigns.edit');
        $paths = $campaign->attachments->pluck('path');
        $this->change($campaign, ['draft'], fn (MarketingCampaign $campaign) => $campaign->delete(), 'draft_deleted');
        $paths->each(fn (string $path) => $this->deleteUnusedFile($path));
    }

    /** A person checked what happened to a message that had no clear answer. */
    public function resolve(MarketingCampaign $campaign, int $recipientId, bool $sent): void
    {
        Gate::authorize('marketing.campaigns.send');
        $recipient = $campaign->recipients()->where('status', 'unknown')->findOrFail($recipientId);
        $recipient->update(['status' => $sent ? 'sent' : 'failed', 'error_message' => ($sent ? 'Marked as sent' : 'Marked as not sent').' by '.auth()->user()->name.'.']);
        $this->audit->record('marketing.recipient_reviewed', $recipient, ['status' => 'unknown'], ['status' => $recipient->status]);
    }

    /** @param list<string> $from */
    private function change(MarketingCampaign $campaign, array $from, \Closure $change, ?string $action = null): MarketingCampaign
    {
        return DB::transaction(function () use ($campaign, $from, $change, $action): MarketingCampaign {
            $locked = MarketingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['campaign' => 'This campaign is now '.mb_strtolower($locked->status_label).', so that is no longer possible.']);
            }
            $before = $locked->status;
            $change($locked);
            if ($action !== null) {
                $this->audit->record('marketing.campaign_'.$action, $locked, ['status' => $before], ['status' => $locked->status]);
            }

            return $locked;
        });
    }

    private function queue(MarketingCampaign $campaign, ?Carbon $at): void
    {
        $campaign->fill(['status' => 'queued', 'scheduled_at' => $at ?? now(), 'started_by' => auth()->id()])->save();
        $this->audit->record('marketing.campaign_started', $campaign, [], ['recipients' => $campaign->recipients()->count(), 'scheduled_at' => $campaign->scheduled_at->toDateTimeString()]);
    }

    /** @param list<array{marketing_contact_id:?int,address:string,fields:array<string,string>}> $rows */
    private function addRecipients(MarketingCampaign $campaign, array $rows): void
    {
        $now = now();
        MarketingRecipient::query()->insert(array_map(static fn (array $row): array => [
            'marketing_campaign_id' => $campaign->id, 'token' => Str::random(40), 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
            'fields' => json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ] + $row, $rows));
    }

    /** A retry shares its parent's files. */
    private function deleteUnusedFile(string $path): void
    {
        if (! MarketingAttachment::query()->where('path', $path)->exists()) {
            Storage::disk('local')->delete($path);
        }
    }

    private function fileName(string $name): string
    {
        $name = (string) preg_replace('/[^\pL\pN ._()-]+/u', '-', basename(str_replace('\\', '/', $name)));
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return mb_substr(pathinfo($name, PATHINFO_FILENAME) ?: 'file', 0, 150).'.'.mb_strtolower($extension);
    }
}
