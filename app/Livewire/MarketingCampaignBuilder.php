<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Models\MarketingCampaign;
use App\Models\MarketingList;
use App\Models\MarketingRecipient;
use App\Services\MarketingCampaignService;
use App\Services\MarketingMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class MarketingCampaignBuilder extends Component
{
    use MarketingScreen, WithFileUploads;

    private const PERMISSION = 'marketing.campaigns.edit';

    #[Locked]
    public int $campaignId;
    #[Locked]
    public string $channel = '';
    public string $name = '';
    public ?int $listId = null;
    public string $subject = '';
    public string $content = '';
    /** @var array<int, string> Chosen column for each tag, in the order the tags appear. */
    public array $columns = [];
    /** @var array<string, string> */
    #[Locked]
    public array $mappings = [];
    public int|string $minGap = 5;
    public int|string $maxGap = 30;
    public int|string $batchSize = 0;
    public int|string $batchMinutes = 0;
    public string $sendAt = '';
    public $upload = null;
    public $image = null;
    public bool $confirming = false;
    /** @var list<string> */
    #[Locked]
    public array $problems = [];

    public function mount(int $campaign): void
    {
        $record = MarketingCampaign::query()->findOrFail($campaign);
        $this->campaignId = $record->id;
        if ($record->status !== 'draft') {
            $this->redirectRoute('marketing.campaigns.show', $record->id);

            return;
        }
        $this->channel = $record->channel;
        $this->name = $record->name;
        $this->listId = $record->marketing_list_id;
        $this->subject = (string) $record->subject;
        $this->content = (string) $record->body;
        $this->mappings = $record->mappings ?? [];
        $this->minGap = $record->min_gap_seconds;
        $this->maxGap = $record->max_gap_seconds;
        $this->batchSize = $record->batch_size;
        $this->batchMinutes = $record->batch_minutes;
    }

    public function updatedColumns(mixed $column, string $index): void
    {
        $tag = MarketingMessage::tags($this->subject, $this->content)[(int) $index] ?? null;
        if ($tag !== null) $this->mappings[mb_strtolower($tag)] = (string) $column;
    }

    public function updatedUpload(MarketingCampaignService $campaigns): void
    {
        $this->validate(['upload' => ['required', 'file', 'max:10240', 'mimes:'.MarketingCampaignService::FILE_TYPES[$this->channel], 'extensions:'.MarketingCampaignService::FILE_TYPES[$this->channel]]]);
        $campaigns->attach($this->campaign(), $this->upload);
        $this->upload = null;
    }

    /** Called by the editor after it uploads a pasted or chosen image. */
    public function addImage(MarketingCampaignService $campaigns): ?string
    {
        abort_unless($this->channel === 'email', 404);
        try {
            $this->validate(['image' => ['required', 'file', 'max:2560', 'mimes:jpg,jpeg,png,gif', 'extensions:jpg,jpeg,png,gif']]);
            $file = $campaigns->attach($this->campaign(), $this->image, inline: true);
        } catch (ValidationException $exception) {
            $this->tell(implode(' ', $exception->validator->errors()->all()), 'warning');

            return null;
        } finally {
            $this->image = null;
        }

        return $file->url(absolute: false);
    }

    public function removeFile(int $id, MarketingCampaignService $campaigns): void
    {
        $campaigns->detach($this->campaign(), $id);
    }

    public function save(MarketingCampaignService $campaigns): void
    {
        if ($this->attempt(fn () => $this->store($campaigns), 'Draft saved.')) $this->dispatch('marketing-saved');
    }

    public function review(MarketingCampaignService $campaigns): void
    {
        Gate::authorize('marketing.campaigns.send');
        $this->validate(['sendAt' => ['nullable', 'date', 'after:now']], ['sendAt.after' => 'Choose a time in the future.']);
        $campaign = $this->store($campaigns);
        $this->dispatch('marketing-saved');
        $this->problems = $campaigns->problems($campaign);
        $this->confirming = $this->problems === [];
    }

    public function start(MarketingCampaignService $campaigns): void
    {
        $this->validate(['sendAt' => ['nullable', 'date', 'after:now']], ['sendAt.after' => 'Choose a time in the future.']);
        $campaign = $this->campaign();
        if ($this->attempt(fn () => $campaigns->start($campaign, $this->sendAt !== '' ? Carbon::parse($this->sendAt) : null), 'Campaign started.')) {
            $this->redirectRoute('marketing.campaigns.show', $campaign->id);
        }
        $this->confirming = false;
    }

    private function store(MarketingCampaignService $campaigns): MarketingCampaign
    {
        $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'listId' => ['nullable', Rule::exists('marketing_lists', 'id')->whereIn('channel', [$this->channel, 'combined'])],
            'subject' => ['nullable', 'string', 'max:200'],
            'content' => ['nullable', 'string', $this->channel === 'email' ? 'max:200000' : 'max:4000'],
            'minGap' => ['required', 'integer', 'min:2', 'max:600'], 'maxGap' => ['required', 'integer', 'gte:minGap', 'max:600'],
            'batchSize' => ['required', 'integer', 'min:0', 'max:1000'], 'batchMinutes' => ['required', 'integer', 'min:0', 'max:1440'],
        ], attributes: ['content' => 'message', 'minGap' => 'shortest gap', 'maxGap' => 'longest gap', 'listId' => 'contact list']);

        return $campaigns->save($this->campaign(), [
            'name' => trim($this->name), 'marketing_list_id' => $this->listId, 'subject' => trim($this->subject), 'body' => $this->content, 'mappings' => $this->mappings,
            'min_gap_seconds' => (int) $this->minGap, 'max_gap_seconds' => (int) $this->maxGap, 'batch_size' => (int) $this->batchSize, 'batch_minutes' => (int) $this->batchMinutes,
        ]);
    }

    private function campaign(): MarketingCampaign
    {
        return MarketingCampaign::query()->findOrFail($this->campaignId);
    }

    public function render(MarketingCampaignService $campaigns)
    {
        $campaign = $this->campaign()->load('attachments');
        // The preview uses what is on screen, not what was last saved.
        $campaign->fill(['marketing_list_id' => $this->listId ?: null, 'subject' => $this->subject, 'body' => $this->channel === 'email' ? MarketingMessage::clean($this->content) : $this->content]);
        $list = MarketingList::query()->find($this->listId);
        $tags = MarketingMessage::tags($this->subject, $this->content);
        $campaign->mappings = MarketingMessage::map($tags, $list?->columns ?? [], $this->mappings);
        $this->columns = array_values($campaign->mappings);
        $audience = $list ? $campaigns->audience($campaign) : null;
        $contact = $audience?->clone()->orderBy('id')->first();
        $sample = new MarketingRecipient(['fields' => $contact?->fields ?? [], 'address' => ($this->channel === 'email' ? $contact?->email : $contact?->phone) ?? '', 'token' => str_repeat('0', 40)]);

        return view('livewire.marketing-campaign-builder', [
            'campaign' => $campaign, 'lists' => MarketingList::query()->whereIn('channel', [$this->channel, 'combined'])->orderBy('name')->get(['id', 'name']),
            'listColumns' => $list?->columns ?? [], 'tags' => $tags, 'audienceCount' => $audience?->count() ?? 0, 'sample' => $sample,
            'sender' => app(\App\Services\SettingsService::class)->get('marketing.sender_email'),
            'previewSubject' => MarketingMessage::subject($campaign, $sample),
            'preview' => $this->channel === 'email' ? MarketingMessage::html($campaign, $sample) : MarketingMessage::text($campaign, $sample),
        ])->layout('components.layouts.app', ['title' => 'Edit campaign']);
    }
}
