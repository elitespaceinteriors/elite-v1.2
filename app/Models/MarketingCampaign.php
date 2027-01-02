<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingCampaign extends Model
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'email' => 'Email'];
    /** Stored states. "Scheduled" and "Waiting" are shown from the times, so they can never disagree with them. */
    public const STATUSES = ['draft' => 'Draft', 'queued' => 'Queued', 'running' => 'Running', 'paused' => 'Paused', 'completed' => 'Completed', 'stopped' => 'Stopped', 'failed' => 'Failed'];

    protected $attributes = ['status' => 'draft'];
    protected $fillable = ['name', 'channel', 'parent_id', 'marketing_list_id', 'subject', 'body', 'mappings', 'min_gap_seconds', 'max_gap_seconds', 'batch_size', 'batch_minutes',
        'status', 'pause_reason', 'scheduled_at', 'next_run_at', 'started_at', 'completed_at', 'hidden_at', 'created_by', 'started_by'];
    protected $casts = ['mappings' => 'array', 'scheduled_at' => 'datetime', 'next_run_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'hidden_at' => 'datetime'];

    public function list(): BelongsTo
    {
        return $this->belongsTo(MarketingList::class, 'marketing_list_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MarketingRecipient::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MarketingAttachment::class)->orderBy('id');
    }

    protected function code(): Attribute
    {
        return Attribute::get(fn (): string => 'MC-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->status === 'queued' && $this->scheduled_at?->isFuture() => 'Scheduled',
            $this->status === 'running' && $this->next_run_at?->gt(now()->addMinute()) => 'Waiting',
            default => self::STATUSES[$this->status],
        });
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['queued', 'running', 'paused'], true);
    }

    /** @return array<string, \Closure|string> */
    public static function recipientCounts(): array
    {
        $counts = ['recipients'];
        foreach (array_keys(MarketingRecipient::STATUSES) as $status) {
            $counts["recipients as {$status}_count"] = fn ($query) => $query->where('status', $status);
        }

        return $counts;
    }
}
