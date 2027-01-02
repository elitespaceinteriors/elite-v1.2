<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Models\MarketingCampaign;
use App\Models\MarketingSuppression;
use App\Services\AuditLogger;
use App\Services\MarketingContactService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class MarketingOptOuts extends Component
{
    use MarketingScreen, WithPagination;

    private const PERMISSION = 'marketing.contacts.view';

    public string $search = '';
    public string $channel = 'whatsapp';
    public string $address = '';
    public string $reason = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function add(MarketingContactService $contacts): void
    {
        Gate::authorize('marketing.contacts.manage');
        $this->validate(['channel' => ['required', Rule::in(array_keys(MarketingCampaign::CHANNELS))], 'address' => ['required', 'string', 'max:254'], 'reason' => ['required', 'string', 'max:255']]);
        $address = $this->channel === 'email' ? $contacts->email($this->address) : $contacts->phone($this->address);
        if ($address === null) {
            $this->addError('address', $this->channel === 'email' ? 'Enter a valid email address.' : 'Enter a valid phone number with its country code.');

            return;
        }
        $contacts->suppress($this->channel, $address, trim($this->reason));
        $this->reset(['address', 'reason']);
        $this->tell('Added. They will not get campaigns on this channel.');
    }

    public function remove(int $id, AuditLogger $audit): void
    {
        Gate::authorize('marketing.contacts.manage');
        $row = MarketingSuppression::query()->findOrFail($id);
        $row->delete();
        $audit->record('marketing.opt_out_removed', $row, $row->only(['channel', 'reason']));
        $this->tell('Removed. They can get campaigns again.');
    }

    public function render()
    {
        return view('livewire.marketing-opt-outs', [
            'rows' => MarketingSuppression::query()->when(trim($this->search) !== '', fn ($query) => $query->where('address', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))->latest('id')->paginate(25),
        ])->layout('components.layouts.app', ['title' => 'Opt-outs']);
    }
}
